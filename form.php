<?php
defined('ABSPATH') || exit;

// Returns an error message, or '' when the file is acceptable.
function mksr_file_error(string $type, array $f): string {
    if (!isset(MKSR_DOCS[$type])) return 'Unknown document type.';
    if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || filesize($f['tmp_name']) > 2 * MB_IN_BYTES) return 'File must be 2 MB or less.';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ok = $type === 'photo' ? ['image/jpeg','image/png'] : ['image/jpeg','image/png','application/pdf'];
    return in_array($mime, $ok, true) ? '' : ($type === 'photo' ? 'Photo must be JPG or PNG.' : 'Only JPG, PNG or PDF.');
}
add_action('wp_ajax_mksr_check', function () {
    check_ajax_referer('mksr');
    if (!current_user_can(MKSR_CAP)) wp_send_json_error('Access denied.', 403);
    $e = mksr_file_error(sanitize_key($_POST['type'] ?? ''), $_FILES['file'] ?? []);
    $e === '' ? wp_send_json_success() : wp_send_json_error($e);
});

function mksr_mask(string $enc): string { return $enc === '' ? '' : 'XXXX XXXX ' . substr(mksr_show($enc), -4); }

function mksr_btn(string $href, string $icon, string $color, string $label, string $extra = ''): string {
    return '<a class="btn btn-outline-' . $color . ' act" href="' . esc_url($href) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '" ' . $extra . '><i class="bi bi-' . $icon . '"></i></a> ';
}
function mksr_trash(string $label): string {
    return '<button class="btn btn-outline-danger act" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"><i class="bi bi-trash"></i></button>';
}

// Thumbnail for images, an icon for PDFs. Both link to the download.
function mksr_preview(object $d, string $url): string {
    $href = esc_url(wp_nonce_url(add_query_arg('doc', $d->id, $url), 'mksr_doc_' . $d->id));
    $label = esc_attr(MKSR_DOCS[$d->doc_type] ?? $d->doc_type);
    $inner = str_starts_with($d->mime, 'image/') ? '<img class="thumb" src="' . $href . '" alt="' . $label . '">' : '<span class="thumb"><i class="bi bi-file-earmark-pdf fs-1 text-danger"></i></span>';
    return '<a class="saved d-inline-block text-center me-3 mt-2" href="' . $href . '" title="Download ' . $label . '">' . $inner . '<small class="d-block">' . $label . '</small></a>';
}

function mksr_view_form(string $url): void {
    global $wpdb;
    $edit = absint($_GET['edit'] ?? 0);
    $s = $edit ? (array) $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . mksr_t('students') . ' WHERE id=%d', $edit), ARRAY_A) : [];
    $docs = $s ? $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mksr_t('student_documents') . ' WHERE student_id=%d', $edit), OBJECT_K) : [];
    $have = array_column($docs, null, 'doc_type');
    if ($saved = absint($_GET['saved'] ?? 0)) {
        echo '<div class="alert alert-success" role="status"><div class="d-flex justify-content-between align-items-center">Student saved. <a class="btn btn-success btn-sm" target="_blank" href="' . esc_url(add_query_arg(['print'=>$saved, 'auto'=>1], $url)) . '"><i class="bi bi-printer"></i> Print</a></div>';
        foreach ($wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mksr_t('student_documents') . ' WHERE student_id=%d', $saved)) as $d) echo mksr_preview($d, $url);
        echo '</div>';
    }
    echo '<section><h2>' . ($s ? 'Edit ' . esc_html($s['reg_id']) : 'New registration') . '</h2><form id="reg" method="post" enctype="multipart/form-data" class="g" action="' . esc_url($url) . '">';
    wp_nonce_field('mksr');
    echo '<input type="hidden" name="do" value="save"><input type="hidden" name="id" value="' . (int) ($s['id'] ?? 0) . '">';
    $defaults = ['year'=>current_time('Y'), 'admission_date'=>current_time('Y-m-d'), 'district'=>'Bankura'];
    foreach (MKSR_FIELDS as $k => [$label, $type, $req]) {
        $v = $s[$k] ?? ($defaults[$k] ?? '');
        $r = $req ? ' required' : '';
        echo '<label' . ($type === 'textarea' ? ' class="wide"' : '') . '>' . esc_html($label) . ($req ? ' *' : '');
        if (is_array($type)) {
            echo '<select name="f_' . $k . '"' . $r . '><option value="">Select</option>';
            foreach ($type as $o) echo '<option' . selected($v, $o, false) . '>' . esc_html($o) . '</option>';
            echo '</select>';
        } elseif ($type === 'textarea') echo '<textarea name="f_' . $k . '" rows="3" maxlength="191">' . esc_textarea($v) . '</textarea>';
        else echo '<input type="' . $type . '" name="f_' . $k . '" value="' . esc_attr($v) . '"' . $r . '>';
        echo '</label>';
    }
    $masked = mksr_mask($s['aadhaar'] ?? '');
    echo '<label>Aadhaar number (optional)' . ($masked ? ': saved ' . esc_html($masked) : '') . '<input type="text" name="aadhaar" inputmode="numeric" autocomplete="off" pattern="[0-9 ]{12,14}" maxlength="14" placeholder="' . ($masked ? 'Leave blank to keep' : '12 digits') . '"></label>';
    $tcDate = $s['tc_date'] ?? '';
    echo '<div class="wide mksr-tc"><label class="mksr-tc-check"><input type="checkbox" name="tc" value="1"' . checked($tcDate !== '', true, false) . '> TC issued</label>';
    echo '<div class="mksr-tc-date"' . ($tcDate === '' ? ' hidden' : '') . '><label for="mksr-tc-date">TC date<input id="mksr-tc-date" type="date" name="f_tc_date" value="' . esc_attr($tcDate) . '"></label></div></div>';
    echo '<h3 class="wide">Documents (JPG, PNG or PDF, up to 2 MB each)</h3>';
    foreach (MKSR_DOCS as $k => $l) {
        if (isset($have[$k])) {
            echo '<div class="mksr-document-saved"><span class="d-block fw-medium mb-2">' . esc_html($l) . '</span>' . mksr_preview($have[$k], $url) . '<button type="submit" class="btn btn-outline-danger btn-sm" name="remove_doc" value="' . esc_attr($k) . '" formnovalidate onclick="return confirm(&quot;Remove this file?&quot;)">Remove</button></div>';
        } else {
            echo '<div class="mksr-file-field"><label>' . esc_html($l) . '<input type="file" class="doc" data-type="' . $k . '" name="doc_' . $k . '" accept="' . ($k === 'photo' ? '.jpg,.jpeg,.png' : '.jpg,.jpeg,.png,.pdf') . '"><small role="status"></small></label><button type="button" class="btn btn-outline-danger btn-sm mksr-remove-file" disabled>Remove</button></div>';
        }
    }
    if ($s) mksr_student_update_log($edit);
    echo '<div class="wide"><button>' . ($s ? 'Save changes' : 'Submit registration') . '</button></div></form></section>';
    ?><script>
document.addEventListener('DOMContentLoaded',()=>{const f=document.getElementById('reg'),max=<?php echo (int) wp_max_upload_size(); ?>,today=<?php echo wp_json_encode(current_time('Y-m-d')); ?>,save=f.querySelector('button[type=submit]:not([name=remove_doc])'),state={};
const sync=()=>{save.disabled=Object.values(state).some(Boolean)};
f.querySelectorAll('.doc').forEach(i=>i.addEventListener('change',async()=>{const m=i.parentNode.querySelector('small'),k=i.dataset.type,file=i.files[0],remove=i.closest('.mksr-file-field')?.querySelector('.mksr-remove-file');if(remove)remove.disabled=!file;
const show=(t,c,busy)=>{m.textContent=t;m.className='d-block text-'+c;if(busy)m.insertAdjacentHTML('afterbegin','<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>')};i.setCustomValidity('');state[k]=false;
if(!file){show('','muted');return sync()}
state[k]=true;sync();show('Checking…','secondary',true);let error='';
if(file.size>2097152)error='File must be 2 MB or less.';else try{const d=new FormData();d.append('action','mksr_check');d.append('_ajax_nonce',f.querySelector('[name=_wpnonce]').value);d.append('type',k);d.append('file',file);
const r=await(await fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,{method:'POST',body:d,credentials:'same-origin'})).json();if(!r.success)error=r.data}catch(e){error='Could not check the file. Choose it again.'}
if(i.files[0]!==file)return;
show(error||'✓ File accepted',error?'danger':'success');i.setCustomValidity(error);state[k]=!!error;sync()}));
f.querySelectorAll('.mksr-remove-file').forEach(b=>b.addEventListener('click',()=>{
const field=b.closest('.mksr-file-field'),input=field?.querySelector('input[type=file]');if(!input)return;
input.value='';input.dispatchEvent(new Event('change'));field.querySelectorAll('img.thumb,span.spinner-border').forEach(e=>e.remove());
const status=field.querySelector('small[role=status]');if(status){status.textContent='';status.className=''}
input.setCustomValidity('');state[input.dataset.type]=false;sync();b.disabled=true;
}));
const tc=f.querySelector('[name=tc]'),tcDate=f.querySelector('[name=f_tc_date]'),tcWrap=f.querySelector('.mksr-tc-date');
const syncTc=(reset=false)=>{if(!tc||!tcDate||!tcWrap)return;tcWrap.hidden=!tc.checked;tcDate.required=tc.checked;if(tc.checked&&(reset||!tcDate.value))tcDate.value=today};
tc?.addEventListener('change',()=>syncTc(true));syncTc();
f.addEventListener('submit',e=>{let n=0;f.querySelectorAll('.doc').forEach(i=>n+=i.files[0]?.size||0);if(n>max){e.preventDefault();alert('The selected files are too large together. Upload some of them later.')}})});
</script><?php
}
