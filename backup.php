<?php
defined('ABSPATH') || exit;

function mksr_settings_save(array $p): void {
    $d = get_option('mksr_drive') ?: [];
    $id = sanitize_text_field($p['client_id'] ?? '');
    $folder = sanitize_text_field($p['folder'] ?? '');
    if ($folder !== '' && !preg_match('/^[A-Za-z0-9_-]+$/D', $folder)) wp_die('Invalid Drive folder ID.', '', ['back_link'=>true]);
    mksr_schedule_save($p);
    if ($id !== ($d['id'] ?? '')) unset($d['refresh']);
    foreach (['secret', 'refresh'] as $k) { $v = trim((string) ($p[$k] ?? '')); if ($v !== '') $d[$k] = mksr_hide($v); }
    $d = ['id'=>$id, 'folder'=>$folder, 'on'=>!empty($p['drive_on']), 'keep'=>absint($p['drive_keep'] ?? 30)] + $d;
    update_option('mksr_drive', $d, false);
}

function mksr_view_backup(string $url): void {
    $c = (get_option('mksr_schedule') ?: []) + ['time'=>'02:00', 'keep'=>7, 'on'=>false];
    $d = (get_option('mksr_drive') ?: []) + ['id'=>'', 'folder'=>'', 'on'=>false, 'keep'=>30];
    $files = glob(mksr_dir() . '/*.mkbak');
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    $remote = []; $error = '';
    if (!empty($d['refresh'])) { try { $remote = mksr_drive_list(); } catch (RuntimeException $e) { $error = $e->getMessage(); } }
    $form = function (string $do, string $attr = '') use ($url) {
        echo '<form method="post" action="' . esc_url($url) . '" ' . $attr . '>'; wp_nonce_field('mksr');
        echo '<input type="hidden" name="do" value="' . $do . '">';
    };
    $row = function (string $name, int $time, $size, string $get, string $do, string $field, string $value) use ($form, $url) {
        echo '<tr><td class="text-break">' . esc_html($name) . '<td>' . esc_html(wp_date('Y-m-d H:i', $time)) . '<td class="text-nowrap">' . esc_html(size_format($size, 1)) . '<td class="text-end text-nowrap">';
        echo '<a class="btn btn-outline-secondary btn-sm me-2" href="' . esc_url(wp_nonce_url(add_query_arg($get, $value, $url), 'mksr_bak')) . '">Download</a>';
        $form($do, 'class="d-inline" onsubmit="return confirm(\'Delete this backup?\')"');
        echo '<input type="hidden" name="' . $field . '" value="' . esc_attr($value) . '"><button class="btn btn-link link-danger btn-sm">Delete</button></form>';
    };
    $next = wp_next_scheduled('mksr_daily');
    $msg = ['now'=>'Backup created.', 'remove'=>'Backup deleted.', 'gdelete'=>'Drive backup deleted.', 'restore'=>'Backup restored.', 'settings'=>'Settings saved.', 'gtest'=>'Google Drive connection works.', 'gdisconnect'=>'Google Drive disconnected.'][sanitize_key($_GET['done'] ?? '')] ?? '';
    $input = fn(string $name, string $label, string $type, string $value = '', string $help = '') => print '<label class="d-block mb-3 w-100">' . esc_html($label) . '<input class="form-control" type="' . $type . '" name="' . $name . '" value="' . esc_attr($value) . '"' . ($type === 'number' ? ' min="0"' : '') . ($type === 'password' ? ' autocomplete="new-password"' : '') . '>' . ($help ? '<small class="text-secondary d-block mt-1">' . esc_html($help) . '</small>' : '') . '</label>';
    $switch = fn(string $name, string $label, bool $on) => print '<div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="mksr-switch-' . esc_attr($name) . '" name="' . esc_attr($name) . '" value="1"' . checked($on, true, false) . '><label class="form-check-label" for="mksr-switch-' . esc_attr($name) . '">' . esc_html($label) . '</label></div>';
    ?>
<p class="text-secondary">Backs up all student records, documents and institution settings. Use a backup to roll this site back, or download it and restore it on another site.</p>
<div class="row g-4"><div class="col-xl-7">
<h6>Backups</h6>
<p>Last backup: <?php echo $files ? esc_html(wp_date('Y-m-d H:i', filemtime($files[0])) . ' · ' . basename($files[0])) : 'never'; ?></p>
<p>Next automatic backup: <?php echo $next ? esc_html(wp_date('Y-m-d H:i', $next)) : ($c['on'] ? 'scheduled on next page load' : 'off'); ?></p>
<?php $form('now'); ?><button class="btn btn-primary mb-3"><i class="bi bi-cloud-arrow-down"></i> Backup now</button></form>
<div class="table-responsive"><table><tr><th>File<th>Created<th>Size<th></tr><?php foreach ($files as $f) $row(basename($f), filemtime($f), filesize($f), 'bak', 'remove', 'bak_name', basename($f)); ?></table></div>
<?php if ($msg) echo '<div class="alert alert-success" role="status"><i class="bi bi-info-circle"></i> ' . esc_html($msg) . '</div>';
if (!empty($d['refresh'])) {
    echo '<h6>Google Drive backups</h6><p>Last upload: ' . esc_html(get_option('mksr_drive_last', 'never')) . '</p>' . ($error ? '<div class="alert alert-danger">' . esc_html($error) . '</div>' : '') . '<div class="table-responsive"><table>';
    foreach ($remote as $r) $row($r['name'], strtotime($r['createdTime']), $r['size'] ?? 0, 'gbak', 'gdelete', 'file_id', $r['id']);
    echo '</table></div>';
} ?>
<h6 class="mt-4">Restore</h6>
<p class="text-danger"><strong>A restore replaces all student records, documents and institution settings on this site with those in the backup.</strong> A safety backup of the current data is saved first.</p>
<div class="card card-body"><?php $form('restore', 'class="g" enctype="multipart/form-data"'); ?>
<input class="form-control mb-3" type="file" name="file" accept=".mkbak" aria-label="Backup file">
<label class="d-block mb-3">Or choose a saved backup<select class="form-select" name="stored"><option value="">None</option><?php foreach ($files as $f) echo '<option>' . esc_html(basename($f)) . '</option>'; foreach ($remote as $r) echo '<option value="drive:' . esc_attr($r['id']) . '">Drive: ' . esc_html($r['name']) . '</option>'; ?></select></label>
<label class="d-block mb-3">Type RESTORE to confirm<input class="form-control" name="confirm" pattern="RESTORE" required autocomplete="off"></label>
<button class="btn btn-danger"><i class="bi bi-arrow-counterclockwise"></i> Restore from backup</button></form></div>
</div><div class="col-xl-5">
<h6>Settings</h6><div class="card card-body mb-2"><?php $form('settings'); $switch('on', 'Run a backup automatically every day', $c['on']); ?>
<div class="row"><div class="col-6"><?php $input('time', 'Backup time', 'time', $c['time'], 'Site timezone.'); ?></div><div class="col-6"><?php $input('keep', 'Keep local backups', 'number', (string) $c['keep'], 'Older backups are deleted automatically. 0 keeps all.'); ?></div></div>
<?php $switch('drive_on', 'Also upload every backup to Google Drive', $d['on']);
$input('client_id', 'Client ID', 'text', $d['id']);
$input('secret', 'Client secret', 'password', '', empty($d['secret']) ? '' : 'Saved. Leave blank to keep it.');
$input('refresh', 'Refresh token', 'password', '', empty($d['refresh']) ? 'Paste one, or save and use Connect below.' : 'Connected. Leave blank to keep it.'); ?>
<div class="row"><div class="col-6"><?php $input('folder', 'Drive folder ID', 'text', $d['folder'], 'Optional. Empty uses the plugin’s own folder.'); ?></div><div class="col-6"><?php $input('drive_keep', 'Keep Drive backups', 'number', (string) $d['keep']); ?></div></div>
<button class="btn btn-primary">Save settings</button></form></div>
<?php $form('gtest', 'class="d-inline"'); ?><button class="btn btn-outline-secondary"<?php disabled(empty($d['refresh'])); ?>><i class="bi bi-plug"></i> Test Google Drive connection</button></form>
<?php if (!empty($d['secret'])) { $form('gconnect', 'class="d-inline"'); echo '<button class="btn btn-link">Connect</button></form>'; }
if (!empty($d['refresh'])) { $form('gdisconnect', 'class="d-inline"'); echo '<button class="btn btn-link link-danger">Disconnect</button></form>'; } ?>
<p class="small text-secondary mt-2">Redirect URI for Connect: <code class="text-break"><?php echo esc_html(mksr_redirect_uri()); ?></code></p>
<h6 class="mt-4">How to migrate to another site</h6><ol><li>Install this plugin on the other site and open its Backup &amp; Restore page.</li><li>Download a backup from this site.</li><li>Upload it there, type RESTORE and confirm.</li></ol>
</div></div><?php
}
