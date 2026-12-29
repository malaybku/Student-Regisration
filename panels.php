<?php
defined('ABSPATH') || exit;

function mksr_dummy_photo(string $gender): string {
    $female = $gender === 'Female';
    $male = $gender === 'Male';
    $bg = $female ? '#fce7f3' : ($male ? '#dbeafe' : '#f1f5f9');
    $color = $female ? '#be185d' : ($male ? '#1d4ed8' : '#64748b');
    $hair = $female ? '<path d="M27 39c0-21 9-31 21-31s21 10 21 31v23H27z" fill="' . $color . '"/>' : '';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96"><rect width="96" height="96" rx="14" fill="' . $bg . '"/>' . $hair . '<circle cx="48" cy="35" r="15" fill="' . $color . '"/><path d="M18 88c3-21 13-31 30-31s27 10 30 31" fill="' . $color . '"/></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}
function mksr_student_photo(object $student, ?object $photo, string $url): string {
    $src = $photo ? esc_url(wp_nonce_url(add_query_arg('doc', $photo->id, $url), 'mksr_doc_' . $photo->id)) : esc_attr(mksr_dummy_photo($student->gender));
    return '<img class="mksr-student-photo" src="' . $src . '" alt="' . esc_attr($student->name . ' photo') . '" loading="lazy">';
}

function mksr_view_list(string $url, bool $admin): void {
    global $wpdb;
    $t = mksr_t('students');
    $q = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
    $pg = max(1, absint($_GET['pg'] ?? 1));
    $f = [];
    foreach (['fy','fcaste','fcourse','fsection','ids'] as $k) $f[$k] = sanitize_text_field(wp_unslash($_GET[$k] ?? ''));
    $like = '%' . $wpdb->esc_like($q) . '%';
    $cols = ['reg_id','udise','application_id','name','father','mother','mobile','guardian_mobile'];
    $where = $wpdb->prepare('WHERE (' . implode(' LIKE %s OR ', $cols) . ' LIKE %s)', array_fill(0, count($cols), $like));
    foreach (['fy'=>'year', 'fcaste'=>'caste', 'fcourse'=>'course', 'fsection'=>'section'] as $k => $col) if ($f[$k] !== '') $where .= $wpdb->prepare(" AND $col=%s", $f[$k]);
    if ($f['ids'] !== '') $where .= ' AND id IN (' . implode(',', array_map('absint', explode(',', $f['ids']))) . ')';
    $years = $wpdb->get_col("SELECT DISTINCT year FROM $t ORDER BY year DESC");
    $rows = $wpdb->get_results("SELECT * FROM $t $where ORDER BY id DESC LIMIT 25 OFFSET " . ($pg - 1) * 25);
    $found = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t $where");
    $photos = [];
    if ($rows) {
        $ids = array_map(fn($r) => (int) $r->id, $rows);
        $sql = 'SELECT student_id,id,doc_type,mime,file FROM ' . mksr_t('student_documents') . " WHERE doc_type='photo' AND student_id IN (" . implode(',', $ids) . ')';
        $photoRows = $wpdb->get_results($sql);
        foreach ($photoRows as $photo) $photos[(int) $photo->student_id] = $photo;
    }
    ?>
<section id="list"><style>.head{display:none}@media print{.head{display:block}}</style><div class="head"><?php mksr_letterhead(); ?></div><h2>Students (<?php echo $found; ?>)</h2>
<form class="no student-filters" method="post" action="<?php echo esc_url($url); ?>"><?php wp_nonce_field('mksr'); ?><input type="hidden" name="do" value="search">
<label class="wide">Search<input name="q" value="<?php echo esc_attr($q); ?>" placeholder="ID, name, father, mother, mobile or 12-digit Aadhaar" autocomplete="off"></label>
<?php foreach (['fy'=>['Year', $years], 'fcaste'=>['Caste category', MKSR_FIELDS['caste'][1]], 'fcourse'=>['Class / course', MKSR_FIELDS['course'][1]], 'fsection'=>['Section', MKSR_FIELDS['section'][1]]] as $k => [$label, $options]) {
    echo '<label>' . esc_html($label) . '<select name="' . $k . '"><option value="">All</option>';
    foreach ($options as $o) echo '<option' . selected($f[$k], $o, false) . '>' . esc_html($o) . '</option>';
    echo '</select></label>';
} ?>
<div class="student-filter-actions d-flex gap-2"><button>Search</button> <a class="btn btn-outline-secondary btn-sm" href="<?php echo esc_url($url); ?>">Reset</a> <button type="button" onclick="print()">Print</button></div>
<?php if ($f['ids'] !== '') echo '<div class="wide text-secondary">Showing Aadhaar search results.</div>'; ?></form>
<table><tr><th>Photo<th>U-DISE code<th>Admission No<th>Name<th>Father<th>Course<th>Section<th>Roll number<th>Year<th>Mobile<th class="no">Actions</tr>
<?php foreach ($rows as $r) {
    echo '<tr><td>' . mksr_student_photo($r, $photos[(int) $r->id] ?? null, $url) . '</td>';
    foreach (['udise','application_id','name','father','course','section','roll_number','year','mobile'] as $k) echo '<td>' . esc_html($r->$k);
    echo '<td class="no text-nowrap">';
    if (!empty($r->tc_date)) {
        $time = strtotime($r->tc_date);
        echo '<span class="badge text-bg-warning me-1">TC</span><span class="small">' . esc_html($time ? date('d/m/Y', $time) : $r->tc_date) . '</span> ';
    } else {
        echo mksr_btn(add_query_arg('print', $r->id, $url), 'eye', 'secondary', 'View', 'target="_blank"');
    }
    echo mksr_btn(add_query_arg('edit', $r->id, mksr_url('registration')), 'pencil', 'primary', 'Edit');
    if (empty($r->tc_date)) echo mksr_btn(add_query_arg(['print'=>$r->id, 'auto'=>1], $url), 'printer', 'success', 'Print', 'target="_blank"');
    if ($admin) { echo '<form method="post" onsubmit="return confirm(\'Delete this student?\')">'; wp_nonce_field('mksr'); echo '<input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="' . (int) $r->id . '">' . mksr_trash('Delete') . '</form>'; }
    echo '</td>';
} ?></table>
<div class="head"><?php mksr_signature(); ?></div>
<p class="no"><?php if ($pg > 1) echo '<a href="' . esc_url(add_query_arg(array_map('rawurlencode', array_filter($f + ['q'=>$q])) + ['pg'=>$pg-1], $url)) . '">Previous</a> '; if ($pg * 25 < $found) echo '<a href="' . esc_url(add_query_arg(array_map('rawurlencode', array_filter($f + ['q'=>$q])) + ['pg'=>$pg+1], $url)) . '">Next</a>'; ?></p></section>

<?php }
