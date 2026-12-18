<?php
declare(strict_types=1);
// Web Push nativo (RFC 8291 aes128gcm + VAPID RFC 8292) — só OpenSSL, sem Composer
if (!defined('ENCAIXA')) { http_response_code(403); exit; }

function vapidGenerate(): array {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($k, $pem);
    $d = openssl_pkey_get_details($k)['ec'];
    return ['public' => b64u("\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT)), 'private_pem' => $pem];
}
function ecPublicPem(string $raw65): string {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw65;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}
function derToRawSig(string $der): string {
    $o = 3; $lr = ord($der[$o]); $r = substr($der, $o + 1, $lr); $o += 1 + $lr + 1; $ls = ord($der[$o]); $s = substr($der, $o + 1, $ls);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT); $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    return $r . $s;
}
function vapidJwt(string $endpoint, string $privPem, string $subject): string {
    $u = parse_url($endpoint); $aud = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    $h = b64u(jenc(['typ' => 'JWT', 'alg' => 'ES256'])); $p = b64u(jenc(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $subject]));
    openssl_sign("$h.$p", $sig, openssl_pkey_get_private($privPem), OPENSSL_ALGO_SHA256);
    return "$h.$p." . b64u(derToRawSig($sig));
}
/** criptografa o payload para a assinatura push do navegador */
function webpushEncrypt(string $payload, string $p256dhB64, string $authB64): string {
    $uaPub = b64ud($p256dhB64); $authSecret = b64ud($authB64);
    $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $d = openssl_pkey_get_details($local)['ec'];
    $asPub = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(ecPublicPem($uaPub)), $local, 32);
    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $authSecret);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}
/** envia; retorna o status HTTP (404/410 = assinatura expirada) */
function webpushSend(array $sub, string $payload, array $vapid): int {
    $body = webpushEncrypt($payload, $sub['p256dh'], $sub['auth']);
    $jwt = vapidJwt($sub['endpoint'], $vapid['private_pem'], $vapid['subject'] ?: 'mailto:contato@encaixa.app');
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: normal',
            'Authorization: vapid t=' . $jwt . ', k=' . $vapid['public']]]);
    curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    return $code;
}
