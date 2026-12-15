<?php
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/ai.php';

$page=$_GET['page'] ?? (current_user() ? 'dashboard' : 'home');

if ($page==='logout') {
    if (current_user()) audit($pdo,(int)current_user()['id'],'logout');
    $_SESSION=[]; session_destroy(); header('Location: index.php'); exit;
}

if ($page==='register' && $_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim($_POST['name']??''); $email=strtolower(trim($_POST['email']??'')); $pass=$_POST['password']??'';
    if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($pass)<12) {
        flash('Enter your name, a valid email and a password of at least 12 characters.','error');
    } else {
        try {
            $s=$pdo->prepare('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)');
            $s->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);
            $id=(int)$pdo->lastInsertId(); $_SESSION['user']=['id'=>$id,'name'=>$name,'email'=>$email,'role'=>'customer'];
            audit($pdo,$id,'account_created'); header('Location: index.php?page=dashboard'); exit;
        } catch(Throwable $e) { flash('That email may already be registered.','error'); }
    }
}
if ($page==='login' && $_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $s=$pdo->prepare('SELECT id,name,email,password_hash,role FROM users WHERE email=?');
    $s->execute([strtolower(trim($_POST['email']??''))]); $u=$s->fetch();
    if ($u && password_verify($_POST['password']??'',$u['password_hash'])) {
        session_regenerate_id(true); $_SESSION['user']=['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role']];
        audit($pdo,(int)$u['id'],'login'); header('Location: index.php?page=dashboard'); exit;
    }
    flash('Email or password was not recognized.','error');
}
if ($page==='credit' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_login(); verify_csrf();
    $fields=['bureau','item_type','creditor_name','account_reference','reported_information','reason_disputed','requested_resolution','evidence_summary'];
    $v=[]; foreach($fields as $f) $v[$f]=trim($_POST[$f]??'');
    if ($v['bureau']==='' || $v['creditor_name']==='' || $v['reported_information']==='' || $v['reason_disputed']==='' || $v['requested_resolution']==='') {
        flash('Complete the required fields before creating the case.','error');
    } else {
        $s=$pdo->prepare('INSERT INTO credit_cases(user_id,bureau,item_type,creditor_name,account_reference,reported_information,reason_disputed,requested_resolution,evidence_summary) VALUES(?,?,?,?,?,?,?,?,?)');
        $s->execute([(int)current_user()['id'],$v['bureau'],$v['item_type'],$v['creditor_name'],$v['account_reference'],$v['reported_information'],$v['reason_disputed'],$v['requested_resolution'],$v['evidence_summary']]);
        $id=(int)$pdo->lastInsertId(); audit($pdo,(int)current_user()['id'],'credit_case_created','Case '.$id);
        header('Location: index.php?page=case&id='.$id); exit;
    }
}
if ($page==='generate' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_login(); verify_csrf(); $id=(int)($_POST['id']??0);
    $s=$pdo->prepare('SELECT * FROM credit_cases WHERE id=? AND user_id=?'); $s->execute([$id,(int)current_user()['id']]); $case=$s->fetch();
    if (!$case) { http_response_code(404); exit('Case not found.'); }
    try {
        $letter=draft_dispute_letter($case,$config);
        $u=$pdo->prepare("UPDATE credit_cases SET generated_letter=?,status='ready_for_review' WHERE id=? AND user_id=?");
        $u->execute([$letter,$id,(int)current_user()['id']]); audit($pdo,(int)current_user()['id'],'letter_generated','Case '.$id);
        flash('Draft generated. Review every statement and correct anything that is not accurate.','success');
    } catch(Throwable $e) { flash($e->getMessage(),'error'); }
    header('Location: index.php?page=case&id='.$id); exit;
}
if ($page==='funding' && $_SERVER['REQUEST_METHOD']==='POST') {
    require_login(); verify_csrf();
    $type=$_POST['applicant_type']??'business'; $type=in_array($type,['business','individual'],true)?$type:'business';
    $amount=(float)($_POST['requested_amount']??0);
    $name=trim($_POST['applicant_name']??''); $purpose=trim($_POST['funding_purpose']??'');
    if ($amount<=0 || $amount>100000000 || $name==='' || $purpose==='') flash('Enter a name, valid requested amount and funding purpose.','error');
    else {
        $s=$pdo->prepare('INSERT INTO funding_applications(user_id,applicant_type,applicant_name,business_name,industry,time_in_business,monthly_revenue,requested_amount,funding_purpose,state_code) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $rev=($_POST['monthly_revenue']??'')!==''?(float)$_POST['monthly_revenue']:null;
        $s->execute([(int)current_user()['id'],$type,$name,trim($_POST['business_name']??''),trim($_POST['industry']??''),trim($_POST['time_in_business']??''),$rev,$amount,$purpose,strtoupper(substr(trim($_POST['state_code']??''),0,2))]);
        audit($pdo,(int)current_user()['id'],'funding_application_submitted');
        flash('Your application information was saved for review. This is not a loan approval or lender submission.','success');
    }
    header('Location: index.php?page=funding'); exit;
}

layout_start(ucfirst($page),$config);

if ($page==='home') { ?>
<section class="hero"><p class="gold">CREDIT • CAPITAL • CONNECTIONS</p><h1>Build your next financial move.</h1><p>Cash Flow Empire brings credit-information tools, business funding intake and lender discovery together in one place.</p><a class="btn" href="index.php?page=register">Create your account</a> <a class="btn secondary" href="index.php?page=login">Customer login</a></section>
<div class="grid"><div class="panel"><h2>Credit Center</h2><p>Organize a credit reporting concern and draft a letter based on the facts you provide.</p></div><div class="panel"><h2>Business Funding</h2><p>Submit business funding needs and prepare information for review.</p></div><div class="panel"><h2>Lender Network</h2><p>Explore lender information maintained and verified by the platform administrator.</p></div></div>
<p class="muted">This platform does not guarantee credit repair, financing, or loan approval. It is not a lender merely because an application is submitted.</p>
<?php } elseif ($page==='register') { ?>
<div class="panel"><h1>Create customer account</h1><form method="post"><?=csrf_field()?><div class="field"><label>Name</label><input name="name" required maxlength="120"></div><div class="field"><label>Email</label><input type="email" name="email" required></div><div class="field"><label>Password (12+ characters)</label><input type="password" name="password" minlength="12" required></div><button>Create account</button></form></div>
<?php } elseif ($page==='login') { ?>
<div class="panel"><h1>Customer login</h1><form method="post"><?=csrf_field()?><div class="field"><label>Email</label><input type="email" name="email" required></div><div class="field"><label>Password</label><input type="password" name="password" required></div><button>Log in</button></form></div>
<?php } elseif ($page==='dashboard') { require_login();
$s=$pdo->prepare('SELECT COUNT(*) c FROM credit_cases WHERE user_id=?');$s->execute([current_user()['id']]);$credits=$s->fetch()['c'];
$s=$pdo->prepare('SELECT COUNT(*) c FROM funding_applications WHERE user_id=?');$s->execute([current_user()['id']]);$funds=$s->fetch()['c']; ?>
<h1>Welcome, <?=e(current_user()['name'])?></h1><div class="grid"><div class="stat"><h2><?=$credits?></h2><p>Credit cases</p><a href="index.php?page=credit">Start a credit case →</a></div><div class="stat"><h2><?=$funds?></h2><p>Funding applications</p><a href="index.php?page=funding">Apply for funding →</a></div></div>
<div class="panel"><h2>Your next steps</h2><p>Use the Credit Center to describe a specific reporting issue, or the Funding Center to submit a funding inquiry.</p></div>
<?php } elseif ($page==='credit') { require_login(); ?>
<div class="panel"><h1>Individualized credit dispute workspace</h1><p class="muted">Enter only facts you can support. Do not enter full SSNs, full account numbers, passwords or bank login information.</p>
<form method="post"><?=csrf_field()?><div class="field"><label>Credit bureau / recipient *</label><select name="bureau" required><option value="">Choose recipient</option><option>Equifax</option><option>Experian</option><option>TransUnion</option><option>Furnisher / creditor</option><option>Collection agency</option><option>Other</option></select></div>
<div class="field"><label>Type of item</label><select name="item_type"><option>Account</option><option>Collection</option><option>Personal information</option><option>Payment history</option><option>Balance</option><option>Account status</option><option>Other</option></select></div>
<div class="field"><label>Company reporting the item *</label><input name="creditor_name" required maxlength="190"></div><div class="field"><label>Partial account reference (optional; last 4 only)</label><input name="account_reference" maxlength="20"></div>
<div class="field"><label>What exactly does the report show? *</label><textarea name="reported_information" required></textarea></div><div class="field"><label>Why is this information inaccurate or incomplete? *</label><textarea name="reason_disputed" required></textarea></div><div class="field"><label>What correction are you requesting? *</label><textarea name="requested_resolution" required></textarea></div><div class="field"><label>Evidence you have (describe it; do not upload sensitive files here)</label><textarea name="evidence_summary"></textarea></div><button>Create dispute case</button></form></div>
<?php } elseif ($page==='case') { require_login();$id=(int)($_GET['id']??0);$s=$pdo->prepare('SELECT * FROM credit_cases WHERE id=? AND user_id=?');$s->execute([$id,current_user()['id']]);$c=$s->fetch();if(!$c){echo '<div class="panel">Case not found.</div>';}else{ ?>
<div class="panel"><h1>Credit case #<?=$id?></h1><p><span class="pill"><?=e($c['status'])?></span></p><p><b>Recipient:</b> <?=e($c['bureau'])?> · <b>Company:</b> <?=e($c['creditor_name'])?></p><p><b>Reason:</b> <?=e($c['reason_disputed'])?></p><form method="post" action="index.php?page=generate"><?=csrf_field()?><input type="hidden" name="id" value="<?=$id?>"><button>Generate individualized letter with AI</button></form></div>
<?php if($c['generated_letter']): ?><div class="panel"><h2>AI-generated draft — review before use</h2><div class="letter"><?=e($c['generated_letter'])?></div><p class="muted">This is a draft, not legal advice. Verify every fact and attach only genuine supporting evidence.</p><button onclick="window.print()">Print / Save as PDF</button></div><?php endif; } ?>
<?php } elseif ($page==='funding') { require_login(); ?>
<div class="panel"><h1>Funding inquiry</h1><p class="muted">Submitting this form does not constitute a loan application to a lender, credit decision or approval.</p><form method="post"><?=csrf_field()?>
<div class="field"><label>Applicant type</label><select name="applicant_type"><option value="business">Business</option><option value="individual">Individual</option></select></div><div class="field"><label>Applicant / contact name *</label><input name="applicant_name" required></div><div class="field"><label>Business name (if applicable)</label><input name="business_name"></div><div class="field"><label>Industry</label><input name="industry"></div><div class="field"><label>Time in business</label><input name="time_in_business" placeholder="e.g. 2 years"></div><div class="field"><label>Average monthly business revenue (optional)</label><input type="number" min="0" step="0.01" name="monthly_revenue"></div><div class="field"><label>Requested amount (USD) *</label><input type="number" min="1" step="0.01" name="requested_amount" required></div><div class="field"><label>State (2-letter code)</label><input name="state_code" maxlength="2"></div><div class="field"><label>How will funds be used? *</label><textarea name="funding_purpose" required></textarea></div><button>Submit funding inquiry</button></form></div>
<?php } elseif ($page==='admin') { require_admin();
$users=$pdo->query('SELECT id,name,email,role,created_at FROM users ORDER BY created_at DESC LIMIT 100')->fetchAll();
$cases=$pdo->query('SELECT c.id,u.name,c.bureau,c.creditor_name,c.status,c.created_at FROM credit_cases c JOIN users u ON u.id=c.user_id ORDER BY c.created_at DESC LIMIT 100')->fetchAll();
$apps=$pdo->query('SELECT f.id,u.name,f.applicant_type,f.applicant_name,f.requested_amount,f.status,f.created_at FROM funding_applications f JOIN users u ON u.id=f.user_id ORDER BY f.created_at DESC LIMIT 100')->fetchAll(); ?>
<h1>Administrator dashboard</h1><div class="panel"><h2>Customers</h2><table><tr><th>Name</th><th>Email</th><th>Role</th></tr><?php foreach($users as $u): ?><tr><td><?=e($u['name'])?></td><td><?=e($u['email'])?></td><td><?=e($u['role'])?></td></tr><?php endforeach ?></table></div>
<div class="panel"><h2>Credit cases</h2><table><tr><th>Client</th><th>Recipient</th><th>Company</th><th>Status</th></tr><?php foreach($cases as $c): ?><tr><td><?=e($c['name'])?></td><td><?=e($c['bureau'])?></td><td><?=e($c['creditor_name'])?></td><td><?=e($c['status'])?></td></tr><?php endforeach ?></table></div>
<div class="panel"><h2>Funding inquiries</h2><table><tr><th>Client</th><th>Type</th><th>Applicant</th><th>Amount</th><th>Status</th></tr><?php foreach($apps as $a): ?><tr><td><?=e($a['name'])?></td><td><?=e($a['applicant_type'])?></td><td><?=e($a['applicant_name'])?></td><td>$<?=number_format((float)$a['requested_amount'],2)?></td><td><?=e($a['status'])?></td></tr><?php endforeach ?></table></div>
<?php } else { http_response_code(404); echo '<div class="panel"><h1>Page not found</h1></div>'; }
layout_end();

function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">'; }
