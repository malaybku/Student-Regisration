<?php
defined('ABSPATH') || exit;

const MKSR_INST = ['name'=>'Institution name', 'address'=>'Address', 'phone'=>'Contact number', 'email'=>'Email', 'website'=>'Website', 'signatory'=>'Signatory title', 'footer'=>'Footer note'];

function mksr_inst(): array { return (get_option('mksr_institution') ?: []) + array_fill_keys([...array_keys(MKSR_INST), 'logo'], ''); }

function mksr_inst_save(array $p): void {
    $d = mksr_inst();
    foreach (MKSR_INST as $k => $l) $d[$k] = sanitize_text_field($p['inst_' . $k] ?? '');
    $tmp = $_FILES['logo']['tmp_name'] ?? '';
    if (is_uploaded_file($tmp)) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, ['image/png','image/jpeg'], true) || filesize($tmp) > 200 * KB_IN_BYTES) wp_die('Logo must be a PNG or JPG up to 200 KB.', '', ['back_link'=>true]);
        $d['logo'] = "data:$mime;base64," . base64_encode(file_get_contents($tmp));
    }
    update_option('mksr_institution', $d, false);
}

function mksr_inst_panel(): void {
    $d = mksr_inst();
    echo '<section id="inst" class="no"><h2>Institution settings</h2><form method="post" enctype="multipart/form-data" class="g">';
    wp_nonce_field('mksr');
    echo '<input type="hidden" name="do" value="inst">';
    foreach (MKSR_INST as $k => $l) echo '<label>' . esc_html($l) . '<input name="inst_' . $k . '" value="' . esc_attr($d[$k]) . '"></label>';
    echo '<label>Logo<input type="file" name="logo" accept=".png,.jpg,.jpeg">';
    if ($d['logo']) echo '<span class="saved d-block mt-2"><img class="thumb" alt="Saved logo" src="' . esc_attr($d['logo']) . '"></span>';
    echo '</label><button>Save</button></form></section>';
}

function mksr_letterhead(): void {
    $d = mksr_inst();
    echo '<header style="text-align:center;border-bottom:2px solid #000;padding-bottom:8px">';
    if ($d['logo']) echo '<img alt="" style="max-height:70px" src="' . esc_attr($d['logo']) . '">';
    echo '<h1 style="margin:4px">' . esc_html($d['name'] ?: get_bloginfo('name')) . '</h1><div>' . esc_html($d['address']) . '</div><div>' . esc_html(implode(' | ', array_filter([$d['phone'], $d['email'], $d['website']]))) . '</div></header>';
}

function mksr_signature(): void {
    $d = mksr_inst();
    echo '<p style="margin-top:70px;text-align:right">______________________<br>' . esc_html($d['signatory'] ?: 'Authorised signatory') . '</p><p>Generated: ' . esc_html(wp_date('d/m/Y H:i')) . '</p><p>' . esc_html($d['footer']) . '</p>';
}

function mksr_profile(int $id): never {
    global $wpdb;
    $s = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mksr_t('students') . ' WHERE id=%d', $id), ARRAY_A);
    if (!$s) wp_die('Student not found.');
    $photo = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mksr_t('student_documents') . " WHERE student_id=%d AND doc_type='photo'", $id));
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>' . esc_html($s['reg_id']) . '</title><style>@page{size:A4;margin:14mm}body{font:13px system-ui,sans-serif;max-width:760px;margin:auto;color:#000;background:#fff}table{width:100%;border-collapse:collapse}th,td{border:1px solid #999;padding:5px;text-align:left}th{width:35%}@media print{.no{display:none}}</style>';
    echo '<p class="no"><button onclick="print()">Print / Save as PDF</button></p>';
    mksr_letterhead();
    echo '<h2>Student Profile: ' . esc_html($s['reg_id']) . '</h2>';
    if ($photo) echo '<img alt="Student photograph" style="float:right;width:110px;margin:0 0 8px 8px" src="data:' . esc_attr($photo->mime) . ';base64,' . base64_encode(mksr_load($photo->file)) . '">';
    echo '<table>';
    foreach (MKSR_FIELDS as $k => [$label]) echo '<tr><th>' . esc_html($label) . '<td>' . esc_html($s[$k]);
    echo '<tr><th>Aadhaar<td>' . esc_html(mksr_mask($s['aadhaar']));
    echo '<tr><th>Registered on<td>' . esc_html($s['created_at']) . '</table>';
    mksr_signature();
    if (isset($_GET['auto'])) echo '<script>onload=()=>print()</script>';
    exit;
}
