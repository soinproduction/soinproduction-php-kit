<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
function add_action(...$args): void {}
function add_filter(...$args): void {}
function wp_json_encode($v) { return json_encode($v); }
function wp_salt($scheme) { return 'test-secret-only'; }
function absint($v) { return abs((int)$v); }
function wp_parse_url($v, $component = -1) { return parse_url($v, $component); }
function home_url($path = '') { return 'https://example.test' . $path; }
function esc_url_raw($v, $protocols = []) { return preg_match('~^https?://~', $v) ? $v : ''; }
require dirname(__DIR__) . '/plugins/sp-content-access/index.php';
$check = static function(bool $ok, string $name): void { if (!$ok) throw new RuntimeException($name); };
$payload = ['kind' => 'download', 'resource' => ['url' => 'https://example.test/file.pdf'], 'form' => 12, 'modal' => 21, 'expires' => time()+3600];
$token = sp_content_access_seal($payload);
$check(sp_content_access_open($token) === $payload, 'descriptor round trip');
$check(!str_contains($token, 'file.pdf') && !str_contains(base64_decode(strtr($token, '-_', '+/')), 'file.pdf'), 'URL stays encrypted');
foreach (['', [], substr($token, 0, -8), '!' . $token] as $invalid) $check(sp_content_access_open($invalid) === null, 'malformed descriptor rejected');
$bytes = base64_decode(strtr($token, '-_', '+/')); $bytes[30] = chr(ord($bytes[30]) ^ 1);
$check(sp_content_access_open(rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=')) === null, 'tampered ciphertext rejected');
$expired = $payload; $expired['expires'] = time()-1;
$check(sp_content_access_open(sp_content_access_seal($expired)) === null, 'expired descriptor rejected');
$check(!sp_content_access_has_access($payload), 'closed initially');
$key = sp_content_access_key($payload); $expires = time()+1800;
$_COOKIE['sp_access_'.$key] = $expires . '.forged';
$check(!sp_content_access_has_access($payload), 'forged access rejected');
$_COOKIE['sp_access_'.$key] = $expires . '.' . sp_content_access_cookie_signature($key, $expires);
$check(sp_content_access_has_access($payload), 'valid material access accepted');
$other = $payload; $other['resource']['url'] = 'https://example.test/second.pdf';
$check(!sp_content_access_has_access($other), 'one material never unlocks a second file');
$other = $payload; $other['form']++;
$check(!sp_content_access_has_access($other), 'form binding retained');
$check(sp_content_access_clean(['enabled'=>1,'modal_id'=>'-23','extra'=>'discard']) === ['enabled'=>1,'modal_id'=>23], 'only expected media settings accepted');
foreach (['javascript:alert(1)', 'data:text/plain,bad', '#modal', '', []] as $url) $check(sp_content_access_url($url) === '', 'unsafe download URL rejected');
$check(sp_content_access_url('/file.pdf') === 'https://example.test/file.pdf', 'relative URL resolved');
$media = ['kind'=>'media','resource'=>['value'=>['source'=>'vimeo','url'=>'https://vimeo.com/12345678'],'args'=>['class'=>'one']], 'form'=>12,'modal'=>21];
$other=$media; $other['resource']['args']['class']='two';
$check(sp_content_access_key($other) === sp_content_access_key($media), 'presentation changes do not lose material access');
$other['resource']['value']['poster_id']=999;
$other['resource']['value']['presentation']=['aspect_ratio'=>'4:3'];
$check(sp_content_access_key($other) === sp_content_access_key($media), 'poster and crop changes retain material access');
echo "Content access: encryption, expiry, cookie isolation and URL checks passed.\n";
