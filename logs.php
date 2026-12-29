<?php
defined('ABSPATH') || exit;

function mksr_log_student_changes(array $old, array $new, array $extra = []): void {
    global $wpdb;
    $labels = ['aadhaar'=>'Aadhaar number', 'tc_date'=>'TC date'];
    foreach (MKSR_FIELDS as $k => [$label]) $labels[$k] = $label;
    $changed = [];
    foreach ($new as $k => $v) {
        if (in_array($k, ['aadhaar','created_by','created_at','updated_by','updated_at','reg_id'], true)) continue;
        if (!array_key_exists($k, $old)) continue;
        if ((string) ($old[$k] ?? '') !== (string) $v) $changed[$k] = $labels[$k] ?? $k;
    }
    foreach ($extra as $k => $label) $changed[$k] = $label;
    if (!$changed) return;
    $user = wp_get_current_user();
    $name = mb_substr($user->display_name ?: $user->user_login, 0, 191);
    $now = current_time('mysql');
    foreach ($changed as $field) {
        $wpdb->insert(mksr_t('student_updates'), [
            'student_id'=>(int) $old['id'], 'reg_id'=>(string) $old['reg_id'],
            'student_name'=>(string) ($old['name'] ?? ''), 'field'=>$field,
            'updated_by'=>(int) $user->ID, 'updated_by_name'=>$name, 'updated_at'=>$now,
        ]);
    }
}

function mksr_log_date(string $datetime, string $format): string {
    $time = strtotime($datetime);
    return $time ? date($format, $time) : $datetime;
}

function mksr_student_update_log(int $studentId): void {
    global $wpdb;
    $logs = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . mksr_t('student_updates') . ' WHERE student_id=%d ORDER BY updated_at DESC, id DESC', $studentId));
    if (!$logs) return;
    echo '<div class="wide mksr-update-log"><h3>Update log</h3><table><tr><th>Field updated<th>Date<th>Time<th>Updated by</tr>';
    foreach ($logs as $log) echo '<tr><td>' . esc_html($log->field) . '<td>' . esc_html(mksr_log_date($log->updated_at, 'd/m/Y')) . '<td>' . esc_html(mksr_log_date($log->updated_at, 'H:i')) . '<td>' . esc_html($log->updated_by_name ?: 'Unknown user');
    echo '</table></div>';
}

function mksr_view_logs(): void {
    global $wpdb;
    $logs = $wpdb->get_results('SELECT * FROM ' . mksr_t('student_updates') . ' ORDER BY updated_at DESC, id DESC');
    echo '<section><h2>Update log</h2>';
    if (!$logs) {
        echo '<p class="text-secondary">No updates have been recorded.</p></section>';
        return;
    }
    echo '<p class="text-secondary">Complete student update history. Log entries cannot be deleted.</p><table><tr><th>Registration ID<th>Student<th>Field updated<th>Date<th>Time<th>Updated by</tr>';
    foreach ($logs as $log) echo '<tr><td>' . esc_html($log->reg_id) . '<td>' . esc_html($log->student_name ?: 'Unknown student') . '<td>' . esc_html($log->field) . '<td>' . esc_html(mksr_log_date($log->updated_at, 'd/m/Y')) . '<td>' . esc_html(mksr_log_date($log->updated_at, 'H:i')) . '<td>' . esc_html($log->updated_by_name ?: 'Unknown user');
    echo '</table></section>';
}
