<?php
defined('ABSPATH') || exit;

// Stops spreadsheet programs from running cell values as formulas.
function mksr_cell(string $v): string { return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }

function mksr_csv(string $mode): never {
    global $wpdb;
    if (!current_user_can('manage_options')) wp_die('Access denied.');
    check_admin_referer('mksr_csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="students-' . ($mode === 'template' ? 'template' : gmdate('Ymd')) . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    $keys = array_keys(MKSR_FIELDS);
    if ($mode === 'template') { fputcsv($o, $keys, ',', '"', ''); exit; }
    fputcsv($o, ['reg_id', ...$keys], ',', '"', '');
    $year = absint($_GET['y'] ?? 0);
    $sql = 'SELECT * FROM ' . mksr_t('students') . ($year ? $wpdb->prepare(' WHERE year=%s', $year) : '') . ' ORDER BY id';
    foreach ($wpdb->get_results($sql, ARRAY_A) as $r) fputcsv($o, array_map(fn($k) => mksr_cell($r[$k]), ['reg_id', ...$keys]), ',', '"', '');
    exit;
}

function mksr_date(string $v): ?string {
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $f) {
        $d = DateTime::createFromFormat('!' . $f, $v);
        if ($d && !DateTime::getLastErrors()) return $d->format('Y-m-d');
    }
    return null;
}

function mksr_import(array $p): never {
    global $wpdb;
    $tmp = $_FILES['csv']['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp) || !mb_check_encoding(file_get_contents($tmp), 'UTF-8')) wp_die('Choose a CSV file saved as UTF-8.', '', ['back_link'=>true]);
    $h = fopen($tmp, 'r');
    $head = fgetcsv($h, null, ',', '"', '') ?: [];
    $map = [];
    $ignored = [];
    foreach ($head as $i => $col) {
        $col = strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $col)));
        $found = $col === 'reg_id' ? 'reg_id' : null;
        foreach (MKSR_FIELDS as $k => [$label]) if ($col === $k || $col === strtolower($label)) $found = $k;
        if ($found) $map[$i] = $found; else $ignored[] = $col;
    }
    $rows = [];
    while (($r = fgetcsv($h, null, ',', '"', '')) !== false) {
        if ($r !== [null]) $rows[] = $r;
        if (count($rows) > 1000) wp_die('Split the file: 1000 students at most.', '', ['back_link'=>true]);
    }
    $real = ($p['mode'] ?? '') === 'import';
    if ($real) mksr_save_backup('safety');
    $t = mksr_t('students');
    $count = ['added'=>0, 'updated'=>0, 'skipped'=>0];
    $errors = [];
    $seen = [];
    foreach ($rows as $n => $r) {
        $line = $n + 2;
        $in = [];
        foreach ($map as $i => $k) {
            $v = sanitize_text_field(preg_replace("/^'(?=[=+\\-@])/", '', (string) ($r[$i] ?? '')));
            if ($v !== '') $in[$k] = $v;
        }
        $old = null;
        if (!empty($in['reg_id'])) {
            $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE reg_id=%s", $in['reg_id']), ARRAY_A);
            if (!$old) { $errors[] = "Line $line: unknown reg_id. Leave it blank for new students."; continue; }
        }
        $dob = mksr_date($in['dob'] ?? '') ?? '';
        if (!$old && !empty($in['application_id'])) $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE application_id=%s", $in['application_id']), ARRAY_A);
        if (!$old) $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE name=%s AND dob=%s AND mobile=%s", $in['name'] ?? '', $dob, $in['mobile'] ?? ''), ARRAY_A);
        $d = [];
        $bad = [];
        foreach (MKSR_FIELDS as $k => [$label, $type, $req]) {
            $v = $in[$k] ?? (string) ($old[$k] ?? '');
            if ($v !== '' && is_array($type)) {
                $match = array_values(array_filter($type, fn($o) => strcasecmp($o, $v) === 0));
                if ($match) $v = $match[0]; else $bad[] = $label;
            } elseif ($v !== '' && $type === 'date') {
                $date = mksr_date($v);
                if ($date) $v = $date; else $bad[] = $label;
            } elseif ($k === 'year' && $v !== '' && (!ctype_digit($v) || $v < 1900 || $v > 2200)) {
                $bad[] = $label;
            }
            if (mb_strlen($v) > 191) $bad[] = $label;
            if ($req && $v === '') $bad[] = $label;
            $d[$k] = $v;
        }
        if ($bad) { $errors[] = "Line $line: check " . implode(', ', array_unique($bad)); continue; }
        $key = strtolower($d['name'] . '|' . $d['dob'] . '|' . $d['mobile']);
        if (isset($seen[$key])) { $errors[] = "Line $line: repeats line {$seen[$key]}"; continue; }
        $seen[$key] = $line;
        if ($old && ($p['dupes'] ?? '') !== 'update') { $count['skipped']++; continue; }
        if ($real) {
            $d['updated_by'] = get_current_user_id();
            $d['updated_at'] = current_time('mysql');
            $ok = $old ? $wpdb->update($t, $d, ['id'=>$old['id']]) : mksr_insert($d);
            if ($ok === false) { $errors[] = "Line $line: could not be saved"; continue; }
            if ($old) mksr_log_student_changes($old, $d);
        }
        $count[$old ? 'updated' : 'added']++;
    }
    $html = '<h2>' . ($real ? 'Import finished' : 'Check only: nothing was saved') . '</h2><p>';
    foreach ($count as $k => $v) $html .= esc_html(ucfirst($k) . ": $v. ");
    $html .= 'Errors: ' . count($errors) . '.</p>';
    if ($ignored) $html .= '<p>Ignored columns: ' . esc_html(implode(', ', $ignored)) . '</p>';
    foreach ($errors as $e) $html .= esc_html($e) . '<br>';
    wp_die($html, 'Import report', ['response'=>200, 'back_link'=>true]);
}

function mksr_csv_panel(): void {
    $url = mksr_url();
    $link = fn(string $m) => wp_nonce_url(add_query_arg('csv', $m, $url), 'mksr_csv');
    echo '<section id="csv" class="no"><h2>Import &amp; export</h2><p><a href="' . esc_url($link('template')) . '">Download import template</a> | <a href="' . esc_url($link('export')) . '">Export all students</a></p>';
    echo '<form><input type="hidden" name="csv" value="export">';
    mksr_hidden();
    wp_nonce_field('mksr_csv', '_wpnonce', false);
    echo '<input type="number" name="y" placeholder="Year" required> <button>Export one year</button></form><h3>Import</h3><form method="post" enctype="multipart/form-data">';
    wp_nonce_field('mksr');
    echo '<input type="hidden" name="do" value="import"><input type="file" name="csv" accept=".csv" required> <select name="dupes"><option value="skip">Skip duplicates</option><option value="update">Update duplicates</option></select> <select name="mode"><option value="check">Check only</option><option value="import">Import</option></select> <button>Run</button></form></section>';
}
