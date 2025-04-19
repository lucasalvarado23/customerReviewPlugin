<?php
// If uninstall not called from WordPress, then exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
delete_option('ce_feedback_email');
delete_option('ce_feedback_redirect_high');
delete_option('ce_feedback_redirect_four');

// Clean up any transients
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ce_feedback_%'");

// Clean up any uploaded files in the uploads directory
$upload_dir = wp_upload_dir();
$feedback_dir = $upload_dir['basedir'] . '/ce-feedback';
if (is_dir($feedback_dir)) {
    array_map('unlink', glob("$feedback_dir/*.*"));
    rmdir($feedback_dir);
} 