<?php
// Offline interoperability check only. This fixture is deliberately stale.
$v = json_decode(file_get_contents(__DIR__.'/../docs/webhook-vector.json'),true,16,JSON_THROW_ON_ERROR);
$headers = $v['headers'];
$body = $v['body'];
$der = base64_decode($v['public'],true);
if (!hash_equals(hash('sha256',$der),$headers['X-LP-Key'])) throw new RuntimeException('key ID');
$key = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split($v['public'],64,"\n")."-----END PUBLIC KEY-----\n");
if (!$key || openssl_pkey_get_details($key)['ec']['curve_name']!=='prime256v1') throw new RuntimeException('public key');
$verify = function ($body,$h) use ($key) {
    $text = implode("\n",['LP-WEBHOOK-1','POST',$h['X-LP-Device'],$h['X-LP-Channel'],$h['X-LP-Version'],
        $h['X-LP-Key'],$h['X-LP-Message'],$h['X-LP-Time'],$h['X-LP-Nonce'],hash('sha256',$body)]);
    return openssl_verify($text,base64_decode($h['X-LP-Signature'],true),$key,OPENSSL_ALGO_SHA256)===1;
};
if (!$verify($body,$headers) || $verify($body.' ',$headers)) throw new RuntimeException('body verification');
foreach (['Device','Channel','Version','Key','Message','Time','Nonce'] as $field) {
    $changed = $headers;
    $changed['X-LP-'.$field] .= '0';
    if ($verify($body,$changed)) throw new RuntimeException($field);
}
echo "PASS Android/JVM signature verified by PHP, changed body and headers rejected\n";
