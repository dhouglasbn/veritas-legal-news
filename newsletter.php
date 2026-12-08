<?php

if (!defined('ABSPATH')) {
    exit; // Prevents users from running this file directly via its URL.
}

function vln_newsletter_shortcode()
{
    wp_enqueue_style('vln-style');

    $html = '<form id="vln-newsletter" class="vln-form" method="post" '
        . 'action="' . esc_url(admin_url('admin-post.php')) . '">'
        . '<input type="hidden" name="action" value="vln_subscribe">'
        . wp_nonce_field('vln_subscribe', 'vln_nonce', true, false)
        . '<label for="vln-email">Email address</label>'
        . '<input type="email" id="vln-email" name="vln_email" '
        . 'autocomplete="email" required>'
        . '<button type="submit">Subscribe</button>'
        . '</form>
        <p class="vln-note">We only use your email to send you this newsletter. 
        Read our <a href="'
        . esc_url(get_privacy_policy_url()) . '">Privacy Policy</a>.</p>';

    $status = sanitize_key($_GET['vln_status'] ?? '');
    $message = vln_newsletter_message($status);
    if (!empty($message)) {
        $html .= '<p class="vln-message">' . esc_html($message) . '</p>';
    }

    return $html;
}

function vln_handle_subscribe()
{
    $nonce = sanitize_text_field(wp_unslash($_POST['vln_nonce'] ?? ''));

    if (!wp_verify_nonce($nonce, 'vln_subscribe')) {
        vln_newsletter_redirect('expired');
    }

    $email = sanitize_text_field(wp_unslash($_POST['vln_email'] ?? ''));

    if (!is_email($email)) {
        vln_newsletter_redirect('invalid');
    }

    $status = vln_save_subscriber($email);
    vln_newsletter_redirect($status);
}

function vln_newsletter_message(string $status): string
{
    $messages = array(
        'success' => 'Thank you for subscribing!',
        'invalid' => 'Please enter a valid email address.',
        'expired' => 'The form expired. Please try again.',
        'error' => 'Something went wrong. Please try again later.'
    );

    return $messages[$status] ?? '';
}

function vln_newsletter_redirect(string $status)
{
    $page = wp_get_referer() ?: home_url('/');
    $url = add_query_arg('vln_status', $status, $page);

    wp_safe_redirect($url . '#vln-newsletter');
    exit;
}

function vln_create_table()
{
    global $wpdb;

    $table = $wpdb->prefix . 'vln_subscribers';
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        email varchar(100) NOT NULL,
        created_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY email (email)
    ) $charset;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
}

function vln_save_subscriber(string $email): string
{
    if (vln_is_subscribed($email)) {
        return 'success';
    }
    global $wpdb;

    $saved = $wpdb->insert(
        $wpdb->prefix . 'vln_subscribers',
        [
            'email' => $email,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ],
        ['%s', '%s'] // means email is text, created_at is text
    );

    if (!$saved) {
        error_log('Veritas Legal News: could not save a subscriber');
        return 'error';
    }

    return 'success';
}

function vln_is_subscribed(string $email): bool
{
    global $wpdb;

    $table = $wpdb->prefix . 'vln_subscribers';
    // get_var returns a value or null
    $id = $wpdb->get_var(
        // always use prepare to prevent SQL INJECTION
        $wpdb->prepare("SELECT id FROM $table WHERE email = %s", $email)
    );

    return !empty($id);
}

add_shortcode('vln_newsletter', 'vln_newsletter_shortcode');
add_action('admin_post_vln_subscribe', 'vln_handle_subscribe');
add_action('admin_post_nopriv_vln_subscribe', 'vln_handle_subscribe');
