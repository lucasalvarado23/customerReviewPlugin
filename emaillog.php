<?php
/**
 * Email Log Viewer
 * View email sending logs for debugging
 * 
 * Access this file directly in your browser: yoursite.com/wp-content/plugins/customer-experience-feedback/emaillog.php
 * Or use: yoursite.com/wp-content/plugins/plugin3.5/emaillog.php
 */

// Security check - only allow logged-in admins
if (!defined('ABSPATH')) {
    // Try to load WordPress
    $wp_load_paths = [
        dirname(dirname(dirname(__FILE__))) . '/wp-load.php',
        dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php',
    ];
    
    $wp_loaded = false;
    foreach ($wp_load_paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            $wp_loaded = true;
            break;
        }
    }
    
    if (!$wp_loaded) {
        die('WordPress not found. Please access this file from WordPress admin or ensure wp-load.php is accessible.');
    }
}

// Check if user is admin
if (!current_user_can('manage_options')) {
    wp_die('You do not have permission to view this log.');
}

// Get log file path
$log_file = plugin_dir_path(__FILE__) . 'email-debug.log';

// Handle log clearing
if (isset($_GET['clear']) && $_GET['clear'] === '1' && check_admin_referer('clear_email_log')) {
    if (file_exists($log_file)) {
        file_put_contents($log_file, '');
    }
    wp_redirect(remove_query_arg('clear'));
    exit;
}

// Read log file
$log_content = '';
$log_exists = file_exists($log_file);
if ($log_exists) {
    $log_content = file_get_contents($log_file);
    if (empty($log_content)) {
        $log_content = 'No email activity logged yet.';
    }
} else {
    $log_content = 'Log file does not exist yet. Email activity will appear here once emails are attempted.';
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Email Debug Log - Customer Feedback Plugin</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            margin: 20px;
            background: #f0f0f1;
        }
        .wrap {
            background: white;
            padding: 20px;
            max-width: 1200px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 {
            margin-top: 0;
            padding-bottom: 10px;
            border-bottom: 1px solid #ddd;
        }
        .log-content {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 20px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.6;
            max-height: 600px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .log-entry {
            margin-bottom: 10px;
            padding: 5px;
        }
        .log-entry.error {
            color: #f48771;
        }
        .log-entry.success {
            color: #4ec9b0;
        }
        .log-entry.info {
            color: #569cd6;
        }
        .log-entry.warning {
            color: #dcdcaa;
        }
        .actions {
            margin: 20px 0;
        }
        .button {
            display: inline-block;
            padding: 8px 16px;
            background: #2271b1;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            border: none;
            cursor: pointer;
            font-size: 14px;
        }
        .button:hover {
            background: #135e96;
        }
        .button-secondary {
            background: #f0f0f1;
            color: #2c3338;
        }
        .button-secondary:hover {
            background: #dcdcde;
        }
        .info-box {
            background: #fff3cd;
            border-left: 4px solid #ffb900;
            padding: 12px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <h1>Email Debug Log</h1>
        
        <div class="info-box">
            <strong>Log File Location:</strong> <?php echo esc_html($log_file); ?><br>
            <strong>Last Updated:</strong> <?php echo $log_exists ? date('Y-m-d H:i:s', filemtime($log_file)) : 'Never'; ?>
        </div>
        
        <div class="actions">
            <a href="<?php echo esc_url(add_query_arg(['clear' => '1'], wp_nonce_url('', 'clear_email_log'))); ?>" class="button button-secondary" onclick="return confirm('Are you sure you want to clear the log?');">Clear Log</a>
            <a href="<?php echo esc_url(admin_url('options-general.php?page=ce-feedback-settings')); ?>" class="button">Back to Settings</a>
            <button onclick="location.reload();" class="button">Refresh</button>
        </div>
        
        <div class="log-content">
<?php echo esc_html($log_content); ?>
        </div>
    </div>
</body>
</html>

