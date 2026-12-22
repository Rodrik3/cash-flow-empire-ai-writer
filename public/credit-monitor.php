<?php
declare(strict_types=1);

/* Cash Flow EMPIIRE LLC • private credit-monitoring demo. No live provider calls. */
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
$nonce = base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
require dirname(__DIR__) . '/app/bootstrap.php';
require_login();

if (getenv('CFE_MONITOR_DEMO_ENABLED') !== '1') {
    http_response_code(503);
    exit('Credit monitoring preview is not enabled yet. Return to your customer dashboard.');
}
$invite = getenv('CFE_MONITOR_INVITE') ?: '';
if (strlen($invite) < 20) {
    http_response_code(503);
    exit('The administrator must configure the private demo invitation.');
}
$uid = (int)(current_user()['id'] ?? 0);
if ($uid < 1) { http_response_code(403); exit('Access denied.'); }
$check = $pdo->prepare('SELECT id FROM users WHERE id = ?');
$check->execute([$uid]);
if (!$check->fetch()) { http_response_code(403); exit('Sign in again.'); }

function cm_hidden(): string {
    return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">';
}
function cm_redirect(string $tab='overview'): void {
    header('Location: credit-monitor.php?tab='.rawurlencode($tab), true, 303);
    exit;
}
function cm_setup(PDO $pdo): void {
    if (getenv('CFE_MONITOR_SETUP') !== '1') return;
    if ($pdo->query("SELECT to_regclass('public.cfe_monitor_demo')")->fetchColumn()) return;
    $pdo->beginTransaction();
    try {
        $pdo->exec('SELECT pg_advisory_xact_lock(72940818)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS public.cfe_monitor_demo (
           user_id BIGINT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
           plan VARCHAR(12) NOT NULL DEFAULT 'premium' CHECK (plan IN ('basic','premium','elite')),
           read_mask INTEGER NOT NULL DEFAULT 0 CHECK (read_mask BETWEEN 0 AND 7),
           sandbox_consent SMALLINT NOT NULL DEFAULT 0 CHECK (sandbox_consent IN (0,1)),
           ai_window BIGINT NOT NULL DEFAULT 0,
           ai_count INTEGER NOT NULL DEFAULT 0
        )");
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}
function cm_safe_post(): void {
    $sent = $_POST['csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected,$sent)) {
        http_response_code(403); exit('Your session expired. Go back and try again.');
    }
}
function cm_notice(string $msg): void { $_SESSION['cm_notice']=$msg; }
function cm_allow_ai(PDO $pdo,int $uid): bool {
    // Limit optional AI costs separately from the existing dispute-letter feature.
    $now=time();
    $q=$pdo->prepare("UPDATE public.cfe_monitor_demo SET
       ai_count=CASE WHEN ai_window < ? THEN 1 ELSE ai_count+1 END,
       ai_window=CASE WHEN ai_window < ? THEN ? ELSE ai_window END
       WHERE user_id=? AND (ai_window < ? OR ai_count < 5) RETURNING user_id");
    $q->execute([$now-3600,$now-3600,$now,$uid,$now-3600]);
    return (bool)$q->fetchColumn();
}
function cm_education(string $topic, array $config): array {
    // Fixed server-authored prompts ONLY. No database record, report, score, user data or text input.
    $topics=cm_topics();
    if (!isset($topics[$topic])) return ['source'=>'Unavailable','text'=>'Choose a listed topic.'];
    $fallback=['source'=>'Built-in educational guide (no AI request)','text'=>$topics[$topic][1]];
    if (getenv('CFE_MONITOR_AI_ENABLED') !== '1') return $fallback;
    $key=$config['openai']['api_key'] ?? '';
    if (!is_string($key) || $key==='') return $fallback;
    $payload=json_encode([
      'model'=>$config['openai']['model'] ?? 'gpt-4.1-mini',
      'instructions'=>'Explain general financial education only. Do not give individualized advice or guarantee scores, deletions or approvals. Only truthful factual disputes. Do not request personal information.',
      'input'=>$topics[$topic][2], 'store'=>false, 'max_output_tokens'=>500
    ]);
    $ch=curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>25,
      CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],CURLOPT_POSTFIELDS=>$payload]);
    $raw=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if ($status<200 || $status>=300 || !is_string($raw)) return ['source'=>'Built-in guide (AI unavailable)','text'=>$topics[$topic][1]];
    $data=json_decode($raw,true); $parts=[];
    foreach (($data['output'] ?? []) as $item) {
        if (($item['type'] ?? '') !== 'message') continue;
        foreach (($item['content'] ?? []) as $part) {
            if (($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) $parts[]=$part['text'];
        }
    }
    return $parts ? ['source'=>'AI-generated general education • review before use','text'=>implode("\n",$parts)] : $fallback;
}
function cm_topics(): array {
    return [
      'errors'=>['Correct credit report errors','Identify the specific inaccurate item, explain the truthful reason, collect supporting evidence, and dispute it with the reporting bureau and, when appropriate, the company reporting it. Keep copies. Do not claim identity theft unless it actually occurred.','Explain how consumers can dispute genuine credit-report inaccuracies using truthful facts and evidence.'],
      'utilization'=>['Credit utilization','Utilization compares revolving balances with limits. Consider reducing balances if feasible and paying on time. Scoring models vary; no change guarantees a score increase.','Explain revolving credit utilization and general ways to manage it.'],
      'payment'=>['Payment history','Review due dates and use reminders or automatic payments if affordable. Accurate negative information cannot be removed simply because it is negative.','Explain payment history and ways to avoid future late payments.'],
      'reports'=>['Understanding reports','Reports contain account and payment information; scores summarize selected information using scoring models. Scores vary by bureau, model and date.','Explain why credit scores and reports differ across bureaus and models.'],
      'funding'=>['Funding readiness','Prepare financial statements, cash flow records and a clear use of funds. Consider fees, repayment schedule and guarantees. Funding approval is not guaranteed.','Explain general business funding readiness and comparisons of loan costs and obligations.']
    ];
}
function cm_array_fixture(): array {
    // Local fixture ONLY; this is not an authorized token, API or credit pull.
    return ['environment'=>'Offline simulation','components'=>['Account enrollment','Three-bureau report','Score tracker','Credit alerts']];
}
$tabs=['overview'=>'Overview','reports'=>'Credit reports','alerts'=>'Credit alerts','membership'=>'Membership','education'=>'AI education','sandbox'=>'Array sandbox'];
$tab=$_GET['tab'] ?? 'overview'; if (!is_string($tab)||!isset($tabs[$tab])) $tab='overview';
$plans=['basic'=>['Basic','9.99','Proposed one-bureau monitoring'],'premium'=>['Premium','24.99','Proposed three-bureau monitoring and alerts'],'elite'=>['Elite','39.99','Proposed premium monitoring and education']];
$scores=[['Experian',712,21,[659,670,678,684,691,712]],['Equifax',698,15,[648,660,664,683,683,698]],['TransUnion',725,18,[677,684,690,703,707,725]]];
$alerts=[['Balance change','Experian','Dec 18','Sample revolving balance decreased.'],['New inquiry','TransUnion','Dec 14','Sample inquiry appeared.'],['Payment update','Equifax','Dec 09','Sample payment status updated.']];
$gate=hash('sha256',$uid.':'.$invite);
$unlocked=isset($_SESSION['cm_gate']) && is_string($_SESSION['cm_gate']) && hash_equals($gate,$_SESSION['cm_gate']);
$answer=null; $error=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
    cm_safe_post();
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>4096) { http_response_code(413); exit('Request too large.'); }
    $action=$_POST['action'] ?? '';
    if ($action==='unlock') {
        $now=time();
        $attempts=$_SESSION['cm_invite_attempts'] ?? ['start'=>$now,'count'=>0];
        if ($attempts['start'] < $now-900) $attempts=['start'=>$now,'count'=>0];
        if ($attempts['count'] >= 5) { http_response_code(429); exit('Too many invitation attempts. Try again in 15 minutes.'); }
        $attempts['count']++;
        $_SESSION['cm_invite_attempts']=$attempts;
        $value=$_POST['invite'] ?? '';
        if (!is_string($value) || !hash_equals($invite,$value)) {
            cm_notice('Invalid invitation.'); cm_redirect();
        }
        unset($_SESSION['cm_invite_attempts']); $_SESSION['cm_gate']=$gate; cm_redirect();
    }
    if (!$unlocked) { http_response_code(403); exit('Private demo invitation required.'); }
}
if ($unlocked) {
    try {
        cm_setup($pdo);
        $q=$pdo->prepare('INSERT INTO public.cfe_monitor_demo (user_id) VALUES (?) ON CONFLICT (user_id) DO NOTHING'); $q->execute([$uid]);
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            $action=$_POST['action'] ?? '';
            if ($action==='plan' && is_string($_POST['plan'] ?? null) && isset($plans[$_POST['plan']])) {
                $q=$pdo->prepare('UPDATE public.cfe_monitor_demo SET plan=? WHERE user_id=?'); $q->execute([$_POST['plan'],$uid]);
                cm_notice('Demo preference saved. No payment was collected.'); cm_redirect('membership');
            } elseif ($action==='read' && in_array($_POST['alert'] ?? null,['0','1','2'],true)) {
                $q=$pdo->prepare('UPDATE public.cfe_monitor_demo SET read_mask=read_mask | CAST(? AS INTEGER) WHERE user_id=?');
                $q->execute([1<<(int)$_POST['alert'],$uid]); cm_redirect('alerts');
            } elseif ($action==='enroll' && ($_POST['consent'] ?? '')==='yes') {
                $q=$pdo->prepare('UPDATE public.cfe_monitor_demo SET sandbox_consent=1 WHERE user_id=?'); $q->execute([$uid]);
                cm_notice('Offline simulation completed. No Array account or credit pull.'); cm_redirect('sandbox');
            } elseif ($action==='education' && is_string($_POST['topic'] ?? null) && isset(cm_topics()[$_POST['topic']])) {
                $tab='education';
                if (getenv('CFE_MONITOR_AI_ENABLED')==='1' && !cm_allow_ai($pdo,$uid)) {
                    $answer=['source'=>'Demo limit reached','text'=>'Choose another session later. Up to five AI requests per hour per account.'];
                } else { $answer=cm_education($_POST['topic'],$config); }
            } elseif ($action==='reset') {
                $q=$pdo->prepare("UPDATE public.cfe_monitor_demo SET plan='premium', read_mask=0, sandbox_consent=0 WHERE user_id=?"); $q->execute([$uid]);
                unset($_SESSION['cm_gate']); cm_redirect();
            } else {
                cm_notice('Choose a valid demo action and confirm consent where required.'); cm_redirect($tab);
            }
        }
        $q=$pdo->prepare('SELECT plan,read_mask,sandbox_consent FROM public.cfe_monitor_demo WHERE user_id=?'); $q->execute([$uid]); $prefs=$q->fetch();
        if (!$prefs) throw new RuntimeException('Missing preference row');
    } catch (Throwable $ex) {
        http_response_code(503);
        $error='Credit monitoring setup is incomplete. Ask the administrator to verify the database migration and permissions.';
    }
}
$notice=$_SESSION['cm_notice'] ?? ''; unset($_SESSION['cm_notice']);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Credit Monitoring | CASH FLOW EMPIIRE LLC</title>
<style nonce="<?=e($nonce)?>">
:root{color-scheme:dark;--bg:#080e0b;--panel:#132019;--line:#2b4435;--gold:#e7c46f;--green:#43df8c;--muted:#a8b6ab;--white:#f4f7f3}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--white);font:15px/1.5 system-ui,sans-serif}a{color:var(--gold)}button,input,select{font:inherit}a,button,input,select{outline-offset:4px}button{background:var(--gold);color:#171a11;border:0;padding:10px 16px;border-radius:8px;font-weight:700;cursor:pointer}button.secondary{background:#263b2e;color:var(--white);border:1px solid var(--line)}button:hover{filter:brightness(1.1)}input:not([type=checkbox]),select{background:#0c1610;border:1px solid var(--line);color:var(--white);padding:11px;border-radius:7px;width:100%;margin:8px 0 14px}h1,h2,h3,p{margin:0}h1{font-size:clamp(28px,4vw,40px);letter-spacing:-1.2px}h2{font-size:19px}p{margin:7px 0}.muted,small{color:var(--muted)}.gold{color:var(--gold)}.green{color:var(--green)}.shell{display:grid;grid-template-columns:225px 1fr;min-height:100vh}.side{padding:28px 19px;border-right:1px solid var(--line);background:#0d1710;display:flex;flex-direction:column;gap:29px;position:sticky;top:0;height:100vh}.brand{display:flex;gap:12px;align-items:center;color:var(--gold);font-weight:850;line-height:1.25;letter-spacing:1px}.monogram{border:1px solid var(--gold);padding:9px;border-radius:9px;font-family:Georgia,serif;font-size:20px}.brand small{display:block;font-size:9px;letter-spacing:1.5px;margin-top:3px}.nav{display:grid;gap:7px}.nav a{text-decoration:none;color:var(--muted);padding:11px 13px;border-radius:8px;white-space:nowrap}.nav a.active{background:#233b2a;color:var(--green);font-weight:700}.sidefooter{margin-top:auto;display:grid;gap:10px}.workspace{width:100%;max-width:1320px;margin:auto;padding:30px 38px;align-self:start}.top{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:23px}.badge{border:1px solid #476747;color:var(--green);padding:5px 10px;border-radius:20px;font-size:12px}.demo{background:#252719;border:1px solid #695a30;border-radius:8px;padding:12px 15px;color:#f1d99d;font-size:13px;margin-bottom:20px}.notice{border:1px solid #3f8052;background:#1d3827;border-radius:8px;padding:12px;margin:12px 0}.panel{background:var(--panel);border:1px solid var(--line);border-radius:13px;padding:20px;min-width:0}.cards{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:20px}.score{text-align:center}.score h2{text-align:left}.gauge{display:block;max-width:190px;width:100%;margin:12px auto 0}.scorevalue{font-size:36px;font-weight:800;line-height:1.1}.split{display:grid;grid-template-columns:1.35fr 1fr;gap:14px;margin-top:16px}.chart{width:100%;height:auto;margin-top:15px}.legend{display:flex;gap:12px;flex-wrap:wrap;font-size:12px}.alert{display:grid;grid-template-columns:1fr auto;align-items:center;gap:12px;padding:13px 0;border-bottom:1px solid var(--line)}.alert p{font-size:13px}.panelhead{display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px}.price{font-size:30px;font-weight:800;color:var(--gold);margin:14px 0}.plan.active{border-color:var(--green)}.plan{display:flex;flex-direction:column;gap:12px}.plan form{margin-top:auto}.spaced{margin-top:16px}.limited{max-width:800px}.answer{white-space:pre-wrap;line-height:1.7;margin-top:10px}.gate{max-width:540px;margin:50px auto;padding:24px}.gate form{margin-top:20px}.links{display:flex;flex-wrap:wrap;gap:12px}footer{color:var(--muted);font-size:12px;margin-top:20px}@media(max-width:960px){.shell{grid-template-columns:185px 1fr}.workspace{padding:24px}.split{grid-template-columns:1fr}.panel{padding:16px}}@media(max-width:650px){.shell{display:block}.side{height:auto;position:static;padding:15px;gap:13px}.nav{display:flex;overflow:auto}.sidefooter{display:none}.workspace{padding:16px}.cards{grid-template-columns:1fr}.score{display:grid;grid-template-columns:1fr 1fr;align-items:center;text-align:left}.gauge{max-width:120px;grid-row:span 3;margin:0}.top{font-size:12px}}
</style></head><body>
<?php if (!$unlocked): ?>
<div class="gate"><div class="brand"><span class="monogram">CE</span><span>CASH FLOW EMPIIRE LLC<small>CREDIT CENTER</small></span></div>
<section class="panel spaced"><h1>Private demo</h1><p class="muted">You're signed in with your existing customer account. Enter your private demo invitation to continue.</p>
<?php if($notice):?><div class="notice"><?=e($notice)?></div><?php endif;?>
<form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="unlock"><label for="invite">Invitation code</label><input type="password" id="invite" name="invite" required maxlength="256" autocomplete="off"><button>Open credit monitoring</button></form>
<p class="spaced"><a href="index.php?page=dashboard">Return to customer dashboard</a></p></section></div>
<?php else: ?>
<div class="shell"><aside class="side"><div class="brand"><span class="monogram">CE</span><span>CASH FLOW<br>EMPIIRE LLC<small>CREDIT CENTER</small></span></div><nav class="nav" aria-label="Credit monitoring">
<?php foreach($tabs as $key=>$label):?><a class="<?=$tab===$key?'active':''?>" href="?tab=<?=e($key)?>" <?=$tab===$key?'aria-current="page"':''?>><?=e($label)?></a><?php endforeach;?>
</nav><div class="sidefooter"><a href="index.php?page=dashboard">Customer dashboard</a><a href="index.php?page=funding">Business funding</a><small>Private demo • no real data</small></div></aside>
<main class="workspace"><div class="top"><small>CASH FLOW EMPIIRE • CREDIT MONITORING</small><span class="badge">● Private demo</span></div>
<div class="demo"><strong>DEMO MODE</strong> — All scores, histories, reports and alerts are fictional. No bureau connection or credit pull.</div>
<?php if($notice):?><div class="notice" role="status"><?=e($notice)?></div><?php endif;?>
<?php if($error):?><section class="panel"><h1>Setup required</h1><p><?=e($error)?></p><a href="index.php?page=dashboard">Return to customer dashboard</a></section>
<?php elseif($tab==='overview'):?>
<h1>Your credit overview</h1><p class="muted">Three sample bureau scores • December 2026</p>
<div class="cards">
<?php foreach($scores as $s):?><article class="panel score"><h2><?=e($s[0])?></h2><svg class="gauge" viewBox="0 0 170 95" role="img" aria-label="Fictional score <?=e((string)$s[1])?> out of 850"><path d="M12 86 A73 73 0 0 1 158 86" fill="none" stroke="#34483c" stroke-width="11" stroke-linecap="round"/><path d="M12 86 A73 73 0 0 1 158 86" fill="none" stroke="#43df8c" stroke-width="11" stroke-linecap="round" pathLength="100" stroke-dasharray="<?=number_format(($s[1]-300)/550*100,2,'.','')?> 100"/><text x="85" y="73" fill="#a8b6ab" font-size="11" text-anchor="middle">SAMPLE SCORE</text></svg><div class="scorevalue"><?=$s[1]?></div><small><span class="green">+<?=$s[2]?> pts</span> from last sample month</small></article><?php endforeach;?>
</div><div class="split"><article class="panel"><h2>Score history</h2><small>Fictional six-month trend</small><svg class="chart" viewBox="0 0 400 195" role="img" aria-label="Fictional credit score trend, July to December">
<?php $colors=['#43df8c','#e7c46f','#80a9da'];$xs=[47,114,181,248,315,382];foreach([640,680,720,760] as $n):$y=160-($n-620)*1.05;?><text x="5" y="<?=$y+4?>" fill="#a8b6ab" font-size="10"><?=$n?></text><line x1="40" y1="<?=$y?>" x2="386" y2="<?=$y?>" stroke="#35483b" stroke-dasharray="3 4"/><?php endforeach;foreach($scores as $i=>$s):$points=[];foreach($s[3] as $j=>$n)$points[]=$xs[$j].','.(160-($n-620)*1.05);?><polyline points="<?=e(implode(' ',$points))?>" fill="none" stroke="<?=$colors[$i]?>" stroke-width="3" stroke-linejoin="round"/><?php endforeach;foreach(['Jul','Aug','Sep','Oct','Nov','Dec'] as $i=>$m):?><text x="<?=$xs[$i]?>" y="185" text-anchor="middle" fill="#a8b6ab" font-size="11"><?=$m?></text><?php endforeach;?></svg><div class="legend"><span class="green">● Experian</span><span class="gold">● Equifax</span><span>● TransUnion</span></div></article>
<article class="panel"><div class="panelhead"><h2>Credit alerts</h2><a href="?tab=alerts">View all</a></div><?php foreach($alerts as $i=>$a):?><div class="alert"><div><strong><?=e($a[0])?></strong><p class="muted"><?=e($a[1].' · '.$a[2])?></p></div><small><?=((int)$prefs['read_mask']&(1<<$i))?'Read':'New'?></small></div><?php endforeach;?></article></div>
<section class="panel spaced"><h2>Understand your credit</h2><p class="muted">Ask general educational questions in a separate assistant that never receives report data.</p><a href="?tab=education">Open AI education</a></section>
<?php elseif($tab==='reports'):?>
<h1>Credit reports</h1><p class="muted">Fictional report summaries only.</p><div class="cards"><?php foreach($scores as $s):?><article class="panel"><h2><?=e($s[0])?></h2><div class="price"><?=$s[1]?></div><p>Sample accounts: 8<br>Sample inquiries: 2<br>Sample utilization: 28%</p><small>Not a real consumer report</small></article><?php endforeach;?></div><section class="panel spaced"><h2>Connect via Array</h2><p>Authorized Array enrollment, credit reports and identity verification are not yet enabled. Do not enter a Social Security number or upload consumer reports.</p><a href="?tab=sandbox">View integration preview</a></section>
<?php elseif($tab==='alerts'):?>
<h1>Credit alerts</h1><p class="muted">Sample in-app alerts only. No email or SMS.</p><section class="panel spaced"><?php foreach($alerts as $i=>$a):?><div class="alert"><div><h3><?=e($a[0])?></h3><p class="muted"><?=e($a[1].' · '.$a[2].' — '.$a[3])?></p></div><?php if((int)$prefs['read_mask']&(1<<$i)):?><small>Read</small><?php else:?><form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="read"><input type="hidden" name="alert" value="<?=$i?>"><button class="secondary">Mark read</button></form><?php endif;?></div><?php endforeach;?></section>
<?php elseif($tab==='membership'):?>
<h1>Membership plans</h1><p class="muted">Proposed monitoring prices. No payment or paid entitlement is activated.</p><div class="cards"><?php foreach($plans as $id=>$p):?><article class="panel plan <?=$prefs['plan']===$id?'active':''?>"><h2><?=e($p[0])?></h2><div class="price">$<?=e($p[1])?><small>/mo</small></div><p><?=e($p[2])?></p><?php if($prefs['plan']===$id):?><span class="green">Selected demo plan</span><?php else:?><form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="plan"><input type="hidden" name="plan" value="<?=e($id)?>"><button>Select demo plan</button></form><?php endif;?></article><?php endforeach;?></div><p class="muted spaced">All demo plans display three fictional bureau scores. Actual coverage, costs and commercial terms must be approved before launch. Credit repair is not included.</p>
<?php elseif($tab==='education'):?>
<h1>AI credit education</h1><p class="muted">Separate from monitoring. Only predefined topics are sent to the education API.</p><section class="panel spaced limited"><form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="education"><label for="topic">Choose a topic</label><select id="topic" name="topic"><?php foreach(cm_topics() as $id=>$t):?><option value="<?=e($id)?>" <?=($_POST['topic']??'')===$id?'selected':''?>><?=e($t[0])?></option><?php endforeach;?></select><button>Explain topic</button></form><?php if($answer):?><p class="gold spaced"><?=e($answer['source'])?></p><div class="answer"><?=e($answer['text'])?></div><?php endif;?><p class="muted spaced">No personal facts, score, report, account details or identity information enters this assistant. General education only; no outcome is guaranteed.</p></section><section class="panel spaced limited"><h2>Existing dispute workspace</h2><p>Use your existing Credit Center for independent, truthful client-supplied facts. Never paste Array or other restricted credit report data into that AI service. The monitoring module has no connection to your existing dispute AI.</p><a href="index.php?page=credit">Return to existing Credit Center</a></section>
<?php elseif($tab==='sandbox'):?>
<h1>Array sandbox</h1><p class="muted">Local integration fixture • no real provider connection.</p><section class="panel spaced limited"><h2>Enrollment simulation</h2><p>There is no identity verification or credit pull. Consent applies only to the offline demo and is not a real credit authorization.</p><?php if((int)$prefs['sandbox_consent']):$fixture=cm_array_fixture();?><p class="green">Offline simulation complete.</p><ul><?php foreach($fixture['components'] as $c):?><li><?=e($c)?></li><?php endforeach;?></ul><?php else:?><form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="enroll"><p><label><input type="checkbox" name="consent" value="yes" required> I understand this is a fictional simulation.</label></p><button>Run offline enrollment</button></form><?php endif;?><p class="spaced"><a href="https://array.com/developers/embedded-demos" target="_blank" rel="noopener noreferrer">Official Array component demos</a></p></section><section class="panel spaced limited"><h2>Reset demo preferences</h2><p>Resets only monitoring demo preferences; your existing account, dispute cases and funding applications remain intact.</p><form method="post"><?=cm_hidden()?><input type="hidden" name="action" value="reset"><button class="secondary">Reset monitoring demo</button></form></section>
<?php endif;?><footer><div class="links"><a href="index.php?page=dashboard">Back to customer dashboard</a><a href="https://dbtcashflow.com/">Main website</a></div><p>Demo only. No actual credit monitoring, underwriting, payment processing or credit repair promise.</p></footer></main></div>
<?php endif;?></body></html>
