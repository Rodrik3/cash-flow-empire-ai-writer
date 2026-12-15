<?php
function draft_dispute_letter(array $case, array $config): string {
    $key = trim($config['openai']['api_key'] ?? '');
    if ($key === '') throw new RuntimeException('AI is not configured yet. Add your API key in the private config/config.php file.');
    $facts = [
        'Bureau or recipient' => $case['bureau'],
        'Item type' => $case['item_type'],
        'Company reporting the item' => $case['creditor_name'],
        'Partial account reference' => $case['account_reference'] ?: 'Not supplied',
        'What the report says' => $case['reported_information'],
        'Why the consumer disputes it' => $case['reason_disputed'],
        'Requested correction' => $case['requested_resolution'],
        'Evidence described by consumer' => $case['evidence_summary'] ?: 'No evidence summary supplied',
    ];
    $instructions = "You are a careful consumer-report correspondence drafting assistant. Draft a clear, original, professional letter using ONLY the supplied facts. Do not invent identity theft, dates, balances, account ownership, payments, legal violations, evidence, or claims. Do not claim that an item must be deleted merely because it is negative. If facts are insufficient, explicitly say the consumer should add/verify facts before sending and list missing information. Ask the recipient to conduct an appropriate investigation and correct or delete information only if it is inaccurate, incomplete, or cannot be verified as required by applicable law. Do not give a legal conclusion. Include a subject line, concise factual explanation, requested action, and an enclosure checklist only for evidence actually described. Use placeholders for consumer address and date. Do not include a full SSN or full account number.";
    $payload = [
        'model' => $config['openai']['model'] ?? 'gpt-4.1-mini',
        'messages' => [
            ['role'=>'system','content'=>$instructions],
            ['role'=>'user','content'=>"Draft an individualized letter from these client-provided facts:\n".json_encode($facts, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)]
        ],
        'temperature' => 0.3
    ];
    $ch=curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch,[
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>60,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$key],
        CURLOPT_POSTFIELDS=>json_encode($payload)
    ]);
    $raw=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $err=curl_error($ch); curl_close($ch);
    if ($raw===false) throw new RuntimeException('AI connection failed: '.$err);
    $data=json_decode($raw,true);
    if ($status<200 || $status>=300) throw new RuntimeException('AI service returned an error. Check API configuration and billing.');
    $text=$data['choices'][0]['message']['content'] ?? '';
    if (!$text) throw new RuntimeException('The AI did not return a letter. Please try again.');
    return $text;
}
