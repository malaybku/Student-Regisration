<?php
defined('ABSPATH') || exit;

function mksr_dashboard_url(): string {
    $page = get_page_by_path('student-dashboard');
    $url = $page ? get_permalink($page) : '';
    return $url ?: home_url('/student-dashboard/');
}
function mksr_login_url(): string {
    $page = get_page_by_path('student-login');
    $url = $page ? get_permalink($page) : '';
    return $url ?: site_url('wp-login.php', 'login');
}
function mksr_logout_redirect(): string {
    return add_query_arg('loggedout', 'true', mksr_login_url());
}
function mksr_create_login_page(): void {
    if (get_page_by_path('student-login')) return;
    wp_insert_post([
        'post_type'=>'page', 'post_status'=>'publish', 'post_title'=>'Student Login',
        'post_name'=>'student-login', 'post_content'=>'[mk_student_login]',
    ]);
}
add_action('init', 'mksr_create_login_page');

function mksr_login_request(): void {
    if (is_user_logged_in()) {
        wp_safe_redirect(mksr_dashboard_url());
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mksr_login'])) return;
    $p = wp_unslash($_POST);
    if (empty($p['_wpnonce']) || !wp_verify_nonce(sanitize_text_field($p['_wpnonce']), 'mksr_login')) {
        $GLOBALS['mksr_login_error'] = 'Your session expired. Please try again.';
        return;
    }
    $credentials = [
        'user_login'=>(string) ($p['log'] ?? ''),
        'user_password'=>(string) ($p['pwd'] ?? ''),
        'remember'=>!empty($p['rememberme']),
    ];
    $GLOBALS['mksr_login_username'] = $credentials['user_login'];
    $user = wp_signon($credentials, is_ssl());
    if (is_wp_error($user)) {
        $GLOBALS['mksr_login_error'] = $user->get_error_message();
        return;
    }
    wp_safe_redirect(mksr_dashboard_url());
    exit;
}

function mksr_login_styles(): void {
    ?>
<style>
.mksr-login-body{margin:0}.mksr-login-page{min-height:100vh;display:grid;place-items:center;padding:32px 16px;background:linear-gradient(135deg,#eef2ff 0%,#f8fafc 55%,#e0f2fe 100%);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#0f172a}
.mksr-login-page *{box-sizing:border-box}.mksr-login-panel{width:100%;max-width:440px;padding:36px;background:#fff;border:1px solid #e2e8f0;border-radius:20px;box-shadow:0 24px 60px #0f172a1f}
.mksr-login-brand{text-align:center;margin-bottom:28px}.mksr-login-logo{display:block;width:84px;height:84px;object-fit:contain;margin:0 auto 16px}.mksr-login-logo-fallback{display:grid;place-items:center;border-radius:20px;background:#4f46e5;color:#fff;font-size:36px;font-weight:700}
.mksr-login-brand h1{margin:0 0 8px;font-size:24px;line-height:1.25}.mksr-login-brand p{margin:0;color:#64748b;font-size:14px}
.mksr-login-form{display:grid;gap:18px}.mksr-login-field{display:grid;gap:7px}.mksr-login-field label{font-size:14px;font-weight:600;color:#334155}
.mksr-login-field input{width:100%;min-height:46px;padding:10px 12px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#0f172a;font:inherit}.mksr-login-field input:focus{outline:3px solid #c7d2fe;border-color:#4f46e5}
.mksr-login-remember{display:flex;align-items:center;gap:8px;color:#475569;font-size:14px}.mksr-login-remember input{width:16px;height:16px;margin:0}
.mksr-login-submit{min-height:46px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font:inherit;font-weight:600;cursor:pointer}.mksr-login-submit:hover{background:#4338ca}.mksr-login-submit:focus{outline:3px solid #c7d2fe;outline-offset:2px}
.mksr-login-message{margin:0 0 20px;padding:12px 14px;border-radius:10px;font-size:14px}.mksr-login-error{border:1px solid #fecaca;background:#fef2f2;color:#b91c1c}.mksr-login-success{border:1px solid #a7f3d0;background:#ecfdf5;color:#047857}
.mksr-login-footer{margin:22px 0 0;text-align:center;color:#64748b;font-size:13px;line-height:1.5}
@media(max-width:480px){.mksr-login-page{padding:16px}.mksr-login-panel{padding:26px 22px}}
</style>
    <?php
}

function mksr_login_content(): void {
    $institution = mksr_inst();
    $name = $institution['name'] ?: get_bloginfo('name');
    $logo = $institution['logo'];
    $error = (string) ($GLOBALS['mksr_login_error'] ?? '');
    $username = (string) ($GLOBALS['mksr_login_username'] ?? '');
    $initial = $name ? mb_substr($name, 0, 1) : 'S';
    ?>
<div class="mksr-login-brand">
<?php if ($logo): ?><img class="mksr-login-logo" src="<?php echo esc_attr($logo); ?>" alt="<?php echo esc_attr($name . ' logo'); ?>"><?php else: ?><div class="mksr-login-logo mksr-login-logo-fallback" aria-hidden="true"><?php echo esc_html($initial); ?></div><?php endif; ?>
<h1><?php echo esc_html($name); ?></h1><p>Student Management System</p></div>
<?php if ($error !== ''): ?><div class="mksr-login-message mksr-login-error" role="alert"><?php echo esc_html($error); ?></div><?php endif; ?>
<?php if (isset($_GET['loggedout'])): ?><div class="mksr-login-message mksr-login-success" role="status">You have been logged out safely.</div><?php endif; ?>
<form class="mksr-login-form" method="post" action="<?php echo esc_url(mksr_login_url()); ?>">
<input type="hidden" name="mksr_login" value="1"><?php wp_nonce_field('mksr_login'); ?>
<div class="mksr-login-field"><label for="mksr-login-user">Username or email</label><input id="mksr-login-user" name="log" type="text" value="<?php echo esc_attr($username); ?>" autocomplete="username" required autofocus></div>
<div class="mksr-login-field"><label for="mksr-login-password">Password</label><input id="mksr-login-password" name="pwd" type="password" autocomplete="current-password" required></div>
<label class="mksr-login-remember"><input type="checkbox" name="rememberme" value="forever"> Remember me</label>
<button class="mksr-login-submit" type="submit">Sign in to dashboard</button></form>
<p class="mksr-login-footer">Authorized staff only. Contact your administrator if you need access.</p>
    <?php
}
function mksr_login_shortcode(): string {
    ob_start();
    mksr_login_styles();
    mksr_login_content();
    return ob_get_clean();
}
add_shortcode('mk_student_login', 'mksr_login_shortcode');

function mksr_render_login_page(): void {
    $institution = mksr_inst();
    $name = $institution['name'] ?: get_bloginfo('name');
    nocache_headers();
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html($name); ?> Login</title><?php mksr_login_styles(); ?></head><body class="mksr-login-body"><main class="mksr-login-page"><section class="mksr-login-panel" aria-label="Institute login"><?php mksr_login_content(); ?></section></main></body></html><?php
}
add_action('template_redirect', function () {
    if (!is_page('student-login')) return;
    mksr_login_request();
    mksr_render_login_page();
    exit;
}, 0);

add_filter('logout_url', function ($logout_url, $redirect) {
    if ($redirect) return $logout_url;
    return add_query_arg('redirect_to', mksr_logout_redirect(), $logout_url);
}, 10, 2);
add_filter('login_redirect', function ($redirect_to, $requested_redirect_to, $user) {
    if ($user instanceof WP_User && $user->has_cap(MKSR_CAP)) return mksr_dashboard_url();
    return $redirect_to;
}, 10, 3);
