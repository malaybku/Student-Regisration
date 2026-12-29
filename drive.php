<?php
defined('ABSPATH') || exit;

// Secrets are stored encrypted and are never part of a backup.
function mksr_hide(string $v): string {
    $iv = random_bytes(12);
    $e = openssl_encrypt($v, 'aes-256-gcm', base64_decode(get_option('mksr_key')), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $e);
}
function mksr_show(string $v): string {
    $r = base64_decode($v);
    return (string) openssl_decrypt(substr($r, 28), 'aes-256-gcm', base64_decode(get_option('mksr_key')), OPENSSL_RAW_DATA, substr($r, 0, 12), substr($r, 12, 16));
}
function mksr_redirect_uri(): string { return admin_url('admin-post.php?action=mksr_oauth'); }

function mksr_http(string $url, array $args = []): array {
    $r = wp_remote_request($url, $args + ['timeout'=>120]);
    if (is_wp_error($r)) throw new RuntimeException($r->get_error_message());
    $code = wp_remote_retrieve_response_code($r);
    if ($code >= 300) throw new RuntimeException("Google returned error $code.");
    return $r;
}
function mksr_token(array $body): array {
    $d = get_option('mksr_drive');
    $r = mksr_http('https://oauth2.googleapis.com/token', ['method'=>'POST', 'body'=>$body + ['client_id'=>$d['id'], 'client_secret'=>mksr_show($d['secret'])]]);
    return json_decode(wp_remote_retrieve_body($r), true);
}
function mksr_api(string $url, array $args = []): array {
    $d = get_option('mksr_drive');
    if (empty($d['refresh'])) throw new RuntimeException('Google Drive is not connected.');
    $t = mksr_token(['grant_type'=>'refresh_token', 'refresh_token'=>mksr_show($d['refresh'])]);
    $args['headers'] = ($args['headers'] ?? []) + ['Authorization'=>'Bearer ' . $t['access_token']];
    return mksr_http($url, $args);
}
function mksr_json(string $url, array $args = []): array {
    return json_decode(wp_remote_retrieve_body(mksr_api($url, $args)), true) ?: [];
}
function mksr_folder(): string {
    if ($set = get_option('mksr_drive')['folder'] ?? '') return $set;
    $q = "name='MK Student Management Backups' and mimeType='application/vnd.google-apps.folder' and trashed=false";
    $f = mksr_json('https://www.googleapis.com/drive/v3/files?q=' . rawurlencode($q));
    if (!empty($f['files'][0]['id'])) return $f['files'][0]['id'];
    return mksr_json('https://www.googleapis.com/drive/v3/files', ['method'=>'POST', 'headers'=>['Content-Type'=>'application/json'],
        'body'=>wp_json_encode(['name'=>'MK Student Management Backups', 'mimeType'=>'application/vnd.google-apps.folder'])])['id'];
}
// Only this site's files are pruned, so two sites sharing an account cannot delete each other's.
function mksr_site(): string { return substr(md5(home_url()), 0, 8); }
function mksr_drive_list(): array {
    $q = "'" . mksr_folder() . "' in parents and trashed=false";
    return mksr_json('https://www.googleapis.com/drive/v3/files?pageSize=1000&orderBy=createdTime%20desc&fields=files(id,name,size,createdTime,appProperties)&q=' . rawurlencode($q))['files'] ?? [];
}
function mksr_drive_url(string $id): string {
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $id)) wp_die('Invalid file.');
    return 'https://www.googleapis.com/drive/v3/files/' . $id;
}
function mksr_drive_get(string $id): string { return wp_remote_retrieve_body(mksr_api(mksr_drive_url($id) . '?alt=media')); }

function mksr_drive_upload(string $name, string $data): void {
    $d = get_option('mksr_drive');
    if (empty($d['refresh']) || empty($d['on'])) return;
    try {
        $r = mksr_api('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id,md5Checksum', ['method'=>'POST',
            'headers'=>['Content-Type'=>'application/json'], 'body'=>wp_json_encode(['name'=>$name, 'parents'=>[mksr_folder()], 'appProperties'=>['site'=>mksr_site()]])]);
        $f = json_decode(wp_remote_retrieve_body(mksr_http(wp_remote_retrieve_header($r, 'location'), ['method'=>'PUT', 'body'=>$data, 'timeout'=>280])), true);
        if (($f['md5Checksum'] ?? '') !== md5($data)) throw new RuntimeException('Uploaded file did not match.');
        update_option('mksr_drive_last', current_time('mysql') . ': success', false);
        $keep = (int) ($d['keep'] ?? 30);
        if ($keep < 1) return;
        $others = array_values(array_filter(mksr_drive_list(), fn($o) => $o['id'] !== $f['id'] && ($o['appProperties']['site'] ?? '') === mksr_site()));
        foreach (array_slice($others, $keep - 1) as $old) mksr_api(mksr_drive_url($old['id']), ['method'=>'DELETE']);
    } catch (Throwable $e) {
        update_option('mksr_drive_last', current_time('mysql') . ': failed. ' . $e->getMessage(), false);
    }
}

function mksr_drive_action(string $do, array $p): void {
    $d = get_option('mksr_drive') ?: [];
    if ($do === 'gtest') {
        try { mksr_json(mksr_drive_url(mksr_folder()) . '?fields=id'); }
        catch (RuntimeException $e) { wp_die(esc_html($e->getMessage()), '', ['back_link'=>true]); }
    } elseif ($do === 'gconnect' && !empty($d['id'])) {
        $state = wp_generate_password(32, false);
        set_transient('mksr_state_' . get_current_user_id(), $state, 600);
        wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id'=>$d['id'], 'redirect_uri'=>mksr_redirect_uri(),
            'response_type'=>'code', 'scope'=>'https://www.googleapis.com/auth/drive.file', 'access_type'=>'offline', 'prompt'=>'consent', 'state'=>$state]));
        exit;
    } elseif ($do === 'gdisconnect') {
        if (!empty($d['refresh'])) wp_remote_post('https://oauth2.googleapis.com/revoke', ['body'=>['token'=>mksr_show($d['refresh'])]]);
        unset($d['refresh']);
        update_option('mksr_drive', $d, false);
    } elseif ($do === 'gdelete') {
        try { mksr_api(mksr_drive_url((string) ($p['file_id'] ?? '')), ['method'=>'DELETE']); }
        catch (RuntimeException $e) { wp_die(esc_html($e->getMessage()), '', ['back_link'=>true]); }
    }
}

add_action('admin_post_mksr_oauth', function () {
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    $key = 'mksr_state_' . get_current_user_id();
    $state = get_transient($key);
    delete_transient($key);
    if (!$state || !hash_equals($state, (string) wp_unslash($_GET['state'] ?? '')) || empty($_GET['code'])) wp_die('Google connection was cancelled or expired.');
    try {
        $t = mksr_token(['grant_type'=>'authorization_code', 'code'=>(string) wp_unslash($_GET['code']), 'redirect_uri'=>mksr_redirect_uri()]);
    } catch (RuntimeException $e) { wp_die(esc_html($e->getMessage())); }
    if (empty($t['refresh_token'])) wp_die('Google did not allow offline access. Please try again.');
    $d = get_option('mksr_drive');
    $d['refresh'] = mksr_hide($t['refresh_token']);
    update_option('mksr_drive', $d, false);
    wp_safe_redirect(admin_url('admin.php?page=mksr-backup'));
    exit;
});

