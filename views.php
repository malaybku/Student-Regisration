<?php
defined('ABSPATH') || exit;

// slug => [title, Bootstrap icon, administrators only]
const MKSR_VIEWS = [
    'dashboard'=>['Dashboard','speedometer2',false], 'registration'=>['New Registration','person-plus',false],
    'students'=>['All Students','people',false], 'import'=>['Import / Export','arrow-left-right',true],
    'backup'=>['Backup & Restore','cloud-arrow-up',true],
    'institution'=>['Institution Settings','gear',true], 'logs'=>['Update Log','clock-history',true],
];

function mksr_view(): string {
    $v = is_admin() ? substr(sanitize_key($_GET['page'] ?? ''), 5) : sanitize_key($_GET['v'] ?? '');
    if (!isset(MKSR_VIEWS[$v]) || (MKSR_VIEWS[$v][2] && !current_user_can('manage_options'))) return 'dashboard';
    return $v;
}
function mksr_slug(string $v): string { return $v === 'dashboard' || $v === '' ? 'mksr' : "mksr-$v"; }
function mksr_url(string $v = ''): string {
    if (is_admin()) return admin_url('admin.php?page=' . mksr_slug($v));
    $page = get_page_by_path('student-dashboard');
    $url = $page ? get_permalink($page) : home_url('/student-dashboard/');
    return $v === '' || $v === 'dashboard' ? $url : add_query_arg('v', $v, $url);
}
function mksr_hidden(): void {
    if (is_admin()) { echo '<input type="hidden" name="page" value="' . esc_attr(mksr_slug(mksr_view())) . '">'; return; }
    echo '<input type="hidden" name="v" value="' . esc_attr(mksr_view()) . '">';
    if (!get_option('permalink_structure')) echo '<input type="hidden" name="page_id" value="' . (int) get_the_ID() . '">';
}

add_action('admin_menu', function () {
    foreach (MKSR_VIEWS as $v => [$title, , $admin]) {
        $cap = $admin ? 'manage_options' : MKSR_CAP;
        if ($v === 'dashboard') add_menu_page($title, 'MK Students', $cap, 'mksr', 'mksr_render', 'dashicons-welcome-learn-more', 26);
        $hook = add_submenu_page('mksr', $title, $title, $cap, mksr_slug($v), 'mksr_render');
        add_action("load-$hook", 'mksr_request');
    }
});

function mksr_render(): void {
    $v = mksr_view();
    $url = mksr_url($v);
    $admin = current_user_can('manage_options');
    $cdn = 'https://cdn.jsdelivr.net/npm/';
    if (!is_admin()) echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html(MKSR_VIEWS[$v][0]) . '</title></head><body>';
    echo '<link rel="stylesheet" href="' . $cdn . 'bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="' . $cdn . 'bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">';
    ?><style>
body{margin:0;background:#f3f4fa}#wpcontent{padding-left:0}#adminmenu a{text-decoration:none}
.mksr{display:flex;min-height:100vh;background:#f3f4fa;font-size:15px}.side{width:235px;flex:none;background:#1e293b;padding-top:14px;display:flex;flex-direction:column}
.side a{display:block;color:#cbd5e1;text-decoration:none;padding:12px 16px}.side a:hover,.side a.on{background:#2b3851;color:#fff}.side i{margin-right:12px}
.side .side-meta{font-size:12px;color:#94a3b8}
.main{flex:1;min-width:0;padding:16px 26px}.mksr .card,.mksr section{border:0;border-radius:14px;box-shadow:0 2px 10px #0f172a12;margin-bottom:16px;overflow-x:auto}
.mksr .main .card{width:100%;max-width:none}
.ico{display:inline-grid;place-items:center;width:38px;height:38px;border-radius:10px;font-size:18px;margin-right:8px}
.mksr .main section{padding:24px}.mksr .main .g{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 16px;align-items:end}
.mksr .g label{font-weight:500;color:#475569;margin:0}.mksr .g .wide{grid-column:1/-1}.mksr .g>button{justify-self:start}
.mksr .main .student-filters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr)) max-content;gap:18px 16px;align-items:end}
.mksr .main .student-filters .wide{grid-column:1/-1}.mksr .main .student-filters .student-filter-actions{grid-column:auto;justify-self:start;white-space:nowrap}
.mksr .main .student-filters label{font-weight:500;color:#475569;margin:0}
.mksr .form-control,.mksr .form-select{display:block;width:100%;max-width:none;min-height:42px;border:1px solid #dbe1ea;border-radius:10px;margin-top:6px;padding:8px 12px;color:#0f172a}
.mksr h2{font-size:1.1rem}.mksr h3{font-size:1rem;margin-top:24px}
@media(max-width:1200px){.mksr .main .student-filters{grid-template-columns:repeat(2,minmax(0,1fr))}.mksr .main .student-filters .student-filter-actions{grid-column:1/-1}}
@media(max-width:600px){.mksr .main .g,.mksr .main .student-filters{grid-template-columns:1fr}.mksr .main .student-filters .wide,.mksr .main .student-filters .student-filter-actions{grid-column:1/-1}}.mksr td form{display:inline}.mksr section form{margin-bottom:12px}.head{display:none}
.mksr .thumb{width:96px;height:96px;object-fit:cover;border:1px solid #dbe1ea;border-radius:10px;display:inline-grid;place-items:center;background:#fff}
.mksr .form-switch{padding-left:2.5em}.mksr .form-switch .form-check-input{float:left;margin-left:-2.5em;width:2em;height:1em;min-width:2em}.mksr .form-switch .form-check-input::before{content:none}.mksr .form-switch .form-check-label{display:inline-block}
.mksr .act{width:36px;height:36px;padding:0;display:inline-grid;place-items:center;border-radius:8px}
.mksr-student-photo{width:48px;height:48px;object-fit:cover;border:1px solid #dbe1ea;border-radius:50%;background:#f1f5f9}
.mksr-tc{display:flex;flex-wrap:wrap;gap:16px;align-items:end}.mksr-tc-check{display:flex;align-items:center;gap:8px}.mksr-tc-date{flex:1;min-width:220px}.mksr-tc-date[hidden]{display:none}
.mksr-update-log{margin-top:8px}.mksr-update-log h3{margin-top:20px}
.mksr-file-field{display:grid;gap:8px}.mksr-file-field .mksr-remove-file{justify-self:start}.mksr-document-saved .btn{margin-top:8px}
@media(max-width:782px){.mksr{display:block}.side{width:auto}.side a{display:inline-block;padding:8px 10px}.main{padding:12px}}
@media print{.side,.top,.no,#adminmenumain,#wpadminbar,#wpfooter{display:none!important}#wpcontent{margin:0!important}.head{display:block}.main{padding:0}}
</style><div class="mksr">
<?php if (!is_admin()) { ?><nav class="side" aria-label="Student management"><h5 class="text-white px-3 pb-3 border-bottom border-secondary"><i class="bi bi-mortarboard"></i><?php echo esc_html(mksr_inst()['name'] ?: get_bloginfo('name')); ?></h5>
<div class="side-meta px-3 pb-3 border-bottom border-secondary">App Version: <?php echo esc_html(MKSR_VERSION); ?></div>
<?php foreach (MKSR_VIEWS as $k => [$title, $icon, $only]) if (!$only || $admin) echo '<a class="' . ($k === $v ? 'on' : '') . '" href="' . esc_url(mksr_url($k)) . '"><i class="bi bi-' . $icon . '"></i>' . esc_html($title) . '</a>'; ?>
<div class="side-meta px-3 py-3 mt-auto">Developed By: <?php echo esc_html(MKSR_DEVELOPER); ?></div></nav><?php } ?>
<div class="main"><div class="top d-flex flex-wrap justify-content-between align-items-center mb-3"><h1 class="h4 m-0"><?php echo esc_html(MKSR_VIEWS[$v][0]); ?></h1>
<div class="text-secondary"><i class="bi bi-person-circle"></i> <?php echo esc_html(wp_get_current_user()->display_name); ?> <a class="btn btn-outline-secondary btn-sm ms-2" href="<?php echo esc_url(wp_logout_url(mksr_logout_redirect())); ?>"><i class="bi bi-box-arrow-right"></i> Logout</a></div></div>
<?php
    if (isset($_GET['done']) && $v !== 'backup') echo '<div class="alert alert-success" role="status">Done.</div>';
    if ($v === 'dashboard') mksr_view_dashboard();
    elseif ($v === 'registration') mksr_view_form($url);
    elseif ($v === 'students') mksr_view_list($url, $admin);
    elseif ($v === 'import') mksr_csv_panel();
    elseif ($v === 'institution') mksr_inst_panel();
    elseif ($v === 'logs') mksr_view_logs();
    else mksr_view_backup($url);
    ?></div></div><script>
(function(){const add=(q,c)=>document.querySelectorAll('.mksr .main '+q).forEach(e=>e.classList.add(...c.split(' ')));
add('section','card card-body');const names={pass:'Backup passphrase',client_id:'Client ID',secret:'Client secret',stored:'Saved backup',file:'Or upload a backup file',time:'Backup time',csv:'CSV file',dupes:'Duplicates',mode:'Action',y:'Academic year',q:'Search by ID, name or mobile',doc_type:'Document type',doc:'File (JPG, PNG or PDF)'};
document.querySelectorAll('.mksr .main section form:not(.student-filters)').forEach(f=>{const fields=f.querySelectorAll('input:not([type=hidden]):not([type=checkbox]),select,textarea');if(!fields.length)return;f.classList.add('g');
fields.forEach(e=>{if(e.closest('label'))return;const l=document.createElement('label');e.before(l);l.append(names[e.name]||e.placeholder||e.name,e)})});
add('input:not([type=checkbox]):not([type=hidden])','form-control');add('textarea','form-control');add('select','form-select');
add('button:not(.act):not(.btn)','btn btn-primary btn-sm');add('table','table table-hover align-middle');
// Preview and loader for every file field.
document.querySelectorAll('.mksr .main input[type=file]').forEach(i=>{let img,load,url;
i.addEventListener('change',()=>{const f=i.files[0],old=i.parentNode.querySelector('.saved');if(url)URL.revokeObjectURL(url);img?.remove();load?.remove();img=load=url=null;if(old)old.classList.toggle('d-none',!!f);
if(!f||!f.type.startsWith('image/'))return;load=document.createElement('span');load.className='spinner-border spinner-border-sm d-block mt-2';i.after(load);
url=URL.createObjectURL(f);img=new Image();img.className='thumb d-block mt-2';img.alt='Selected file preview';img.onload=img.onerror=()=>load?.remove();img.src=url;i.after(img)})});
document.querySelectorAll('.mksr .main form').forEach(f=>f.addEventListener('submit',e=>setTimeout(()=>{const files=[...f.querySelectorAll('input[type=file]')].filter(i=>i.files.length);if(e.defaultPrevented||!files.length)return;
files.forEach(i=>i.insertAdjacentHTML('afterend','<span class="up d-block text-primary mt-1" role="status"><span class="spinner-border spinner-border-sm me-1"></span>Uploading…</span>'));
f.querySelectorAll('button').forEach(b=>b.disabled=true)})));
addEventListener('pageshow',e=>{if(e.persisted){document.querySelectorAll('.mksr .up').forEach(x=>x.remove());document.querySelectorAll('.mksr button').forEach(b=>b.disabled=false)}});
})();
</script><?php
    if (!is_admin()) echo '</body></html>';
}

function mksr_view_dashboard(): void {
    global $wpdb;
    $t = mksr_t('students');
    $n = fn(string $w) => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $w");
    $today = current_time('Y-m-d');
    $cards = [
        ['Total Students',$n('1=1'),'people','primary'], ["Today's Registration",$n($wpdb->prepare('DATE(created_at)=%s', $today)),'calendar-plus','success'],
        ['Total Admissions',$n("admission_date<>''"),'mortarboard','info'], ['Current Year Students',$n($wpdb->prepare('year=%s', current_time('Y'))),'calendar3','warning'],
        ['This Month',$n($wpdb->prepare('created_at LIKE %s', current_time('Y-m') . '%')),'graph-up','primary'], ['Male',$n("gender='Male'"),'gender-male','info'],
        ['Female',$n("gender='Female'"),'gender-female','danger'], ['Other Gender',$n("gender='Other'"),'person','secondary'],
        ['Documents',(int) $wpdb->get_var('SELECT COUNT(*) FROM ' . mksr_t('student_documents')),'folder2','success'],
        ['Courses',(int) $wpdb->get_var("SELECT COUNT(DISTINCT course) FROM $t"),'book','warning'],
    ];
    echo '<div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-3">';
    foreach ($cards as [$label, $value, $icon, $c]) echo '<div class="col"><div class="card p-3 h-100 m-0"><div class="d-flex align-items-center text-secondary"><span class="ico bg-' . $c . '-subtle text-' . $c . '-emphasis"><i class="bi bi-' . $icon . '"></i></span>' . esc_html($label) . '</div><div class="fs-3 fw-bold mt-2">' . $value . '</div></div></div>';
    echo '</div><div class="row g-3">';
    $group = function (string $col) use ($wpdb, $t) {
        return $wpdb->get_results("SELECT $col AS k, COUNT(*) AS c FROM $t GROUP BY k ORDER BY k", OBJECT_K);
    };
    $daily = $group('DATE(created_at)');
    $days = [];
    for ($i = 13; $i >= 0; $i--) { $day = wp_date('Y-m-d', time() - $i * DAY_IN_SECONDS); $days[$day] = (int) ($daily[$day]->c ?? 0); }
    $charts = [['Daily registrations (last 14 days)','bar',$days,8], ['Gender distribution','doughnut',$group('gender'),4],
        ['Year-wise registration','bar',$group('year'),6], ['Month-wise registration','line',$group('LEFT(created_at,7)'),6],
        ['Course-wise students','bar',$group('course'),8], ['Caste category','doughnut',$group('caste'),4]];
    $js = [];
    foreach ($charts as $i => [$title, $type, $rows, $w]) {
        $values = array_map(fn($r) => is_object($r) ? (int) $r->c : $r, array_values($rows));
        $js[] = ['type'=>$type, 'data'=>['labels'=>array_map('strval', array_keys($rows)), 'datasets'=>[['label'=>'Students', 'data'=>$values]]]];
        echo '<div class="col-lg-' . $w . '"><div class="card p-3 h-100 m-0"><h6>' . esc_html($title) . '</h6><div style="position:relative;height:240px"><canvas id="c' . $i . '"></canvas></div></div></div>';
    }
    echo '</div><div class="card p-3 mt-3"><h6>Recent registrations</h6><table><tr><th>Registration ID<th>Admission No<th>Name<th>Course<th>Registered</tr>';
    foreach ($wpdb->get_results("SELECT * FROM $t ORDER BY id DESC LIMIT 5") as $r) echo '<tr><td>' . esc_html($r->reg_id) . '<td>' . esc_html($r->application_id) . '<td>' . esc_html($r->name) . '<td>' . esc_html($r->course) . '<td>' . esc_html($r->created_at);
    echo '</table></div><script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.js"></script><script>if(window.Chart){Chart.defaults.maintainAspectRatio=false;'
        . wp_json_encode($js, JSON_HEX_TAG) . '.forEach((c,i)=>{if(c.type!=="doughnut"){c.data.datasets[0].backgroundColor="#4f46e5";c.options={scales:{y:{beginAtZero:true,ticks:{precision:0}}},plugins:{legend:{display:false}}}}else c.data.datasets[0].backgroundColor=["#4f46e5","#0ea5e9","#10b981","#f59e0b","#ef4444","#8b5cf6"];new Chart(document.getElementById("c"+i),c)})}</script>';
}
