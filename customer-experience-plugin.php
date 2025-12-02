<?php
/*
Plugin Name: Customer Experience Feedback
Description: Allows customers to rate their experience, collects optional details, and sends the feedback via email. Redirects on 4-5 stars if URLs are provided.
Version: 6.3
Author: Lucas
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

if (!defined('ABSPATH')) {
    exit;
}

// Load required files
require_once plugin_dir_path(__FILE__) . 'includes/class-ce-feedback-loader.php';

// Initialize plugin
add_action('plugins_loaded', ['CE_Feedback_Loader', 'init']);

// Register cleanup hook
add_action('ce_feedback_cleanup', ['CE_Feedback_Loader', 'cleanup']);

// Register activation hook to create database table
register_activation_hook(__FILE__, 'ce_feedback_activate');
function ce_feedback_activate() {
    // Load database class
    require_once plugin_dir_path(__FILE__) . 'includes/classes/class-ce-feedback-database.php';
    CE_Feedback_Database::create_table();
}

// Register shortcode
add_shortcode('ce_feedback_form', 'ce_feedback_form_shortcode');

// Enqueue scripts and styles
add_action('wp_enqueue_scripts', 'ce_feedback_enqueue_scripts');
function ce_feedback_enqueue_scripts() {
    wp_enqueue_style('ce-feedback-style', plugin_dir_url(__FILE__) . 'style/style.css', [], '2.7');
    wp_enqueue_script('ce-feedback-script', plugin_dir_url(__FILE__) . 'js/scripts.js', ['jquery'], '2.7', true);

    // Pass settings to JavaScript
    wp_localize_script('ce-feedback-script', 'ce_feedback', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('ce_feedback_nonce'),
        'redirect_high' => get_option('ce_feedback_redirect_high', ''),
        'redirect_four' => get_option('ce_feedback_redirect_four', ''),
        'home_url' => home_url('/'),
        'max_chars' => 2500, // Fixed: matches PHP validation
        'home_url' => home_url('/'), // Ensure home URL is passed
    ]);
}

// Get client IP with proper sanitization
function ce_get_client_ip() {
    $headers = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR'];
    
    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER[$header]));
            $ip_array = array_map('trim', explode(',', $ip));
            $ip = sanitize_text_field($ip_array[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    
    return '';
}

// Add settings page
add_action('admin_menu', 'ce_feedback_settings_menu');
function ce_feedback_settings_menu() {
    add_options_page(
        'Customer Feedback Settings',
        'Feedback Settings',
        'manage_options',
        'ce-feedback-settings',
        'ce_feedback_settings_page'
    );
}

// Settings page content
function ce_feedback_settings_page() {
    // Show success message for GDPR deletion
    if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
        echo '<div class="updated"><p>' . esc_html__('User data deleted successfully.', 'ce-feedback') . '</p></div>';
    }
    
    if (isset($_POST['ce_feedback_settings_save'])) {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'ce_feedback_settings')) {
            wp_die(esc_html__('Security check failed', 'ce-feedback'));
        }
        
        // Handle email addresses with proper sanitization
        $emails = sanitize_text_field(wp_unslash($_POST['ce_feedback_email']));
        $email_array = array_map('trim', explode(',', $emails));
        $valid_emails = array_filter($email_array, 'is_email');
        update_option('ce_feedback_email', implode(',', $valid_emails));
        
        // Sanitize URLs
        $redirect_high = !empty($_POST['ce_feedback_redirect_high']) ? esc_url_raw(wp_unslash($_POST['ce_feedback_redirect_high'])) : '';
        $redirect_four = !empty($_POST['ce_feedback_redirect_four']) ? esc_url_raw(wp_unslash($_POST['ce_feedback_redirect_four'])) : '';
        
        update_option('ce_feedback_redirect_high', $redirect_high);
        update_option('ce_feedback_redirect_four', $redirect_four);
        
        echo '<div class="updated"><p>' . esc_html__('Settings saved!', 'ce-feedback') . '</p></div>';
    }
    
    // Show test email results
    if (isset($_GET['test_email'])) {
        $test_result = sanitize_text_field($_GET['test_email']);
        if ($test_result === 'success') {
            echo '<div class="updated"><p>' . esc_html__('Test email sent successfully! Check your inbox.', 'ce-feedback') . '</p></div>';
        } elseif ($test_result === 'failed') {
            $errors = isset($_GET['errors']) ? sanitize_text_field(urldecode($_GET['errors'])) : '';
            echo '<div class="error"><p><strong>' . esc_html__('Test email failed!', 'ce-feedback') . '</strong><br>';
            echo esc_html__('Error details:', 'ce-feedback') . ' ' . esc_html($errors) . '<br>';
            echo esc_html__('Please check your WordPress email configuration or install an SMTP plugin.', 'ce-feedback') . '</p></div>';
        } elseif ($test_result === 'no_emails') {
            echo '<div class="error"><p>' . esc_html__('No notification emails configured. Please add email addresses above.', 'ce-feedback') . '</p></div>';
        } elseif ($test_result === 'invalid') {
            echo '<div class="error"><p>' . esc_html__('Invalid email addresses configured. Please check your email settings.', 'ce-feedback') . '</p></div>';
        }
    }
    
    $emails = esc_attr(get_option('ce_feedback_email', ''));
    $redirect_high = esc_url(get_option('ce_feedback_redirect_high', ''));
    $redirect_four = esc_url(get_option('ce_feedback_redirect_four', ''));
    ?>
    <div class="wrap">
        <h1>Customer Feedback Settings</h1>
        <form method="post">
            <?php wp_nonce_field('ce_feedback_settings'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="ce_feedback_email">Notification Emails</label></th>
                    <td>
                        <input type="text" name="ce_feedback_email" id="ce_feedback_email" value="<?php echo esc_attr($emails); ?>" class="regular-text">
                        <p class="description">Multiple emails can be added separated by commas</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="ce_feedback_redirect_high">Redirect URL (5 Stars)</label></th>
                    <td><input type="url" name="ce_feedback_redirect_high" id="ce_feedback_redirect_high" value="<?php echo esc_attr($redirect_high); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="ce_feedback_redirect_four">Redirect URL (4 Stars)</label></th>
                    <td><input type="url" name="ce_feedback_redirect_four" id="ce_feedback_redirect_four" value="<?php echo esc_attr($redirect_four); ?>" class="regular-text"></td>
                </tr>
            </table>
            <p class="submit">
                <input type="submit" name="ce_feedback_settings_save" class="button-primary" value="Save Changes">
            </p>
        </form>
        
        <?php if (!empty($emails)) : ?>
        <h2>Test Email</h2>
        <p>Click the button below to send a test email to verify your email configuration is working.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom: 20px;">
            <?php wp_nonce_field('ce_feedback_test_email', 'ce_feedback_test_nonce'); ?>
            <input type="hidden" name="action" value="ce_feedback_test_email">
            <input type="submit" class="button" value="Send Test Email">
        </form>
        <?php endif; ?>
        
        <h2>Email Debug Log</h2>
        <p>View detailed email sending logs to debug email delivery issues.</p>
        <p>
            <a href="<?php echo esc_url(plugin_dir_url(__FILE__) . 'emaillog.php'); ?>" class="button" target="_blank">View Email Log</a>
        </p>
    </div>
    <?php
}

// Updated shortcode with file upload
function ce_feedback_form_shortcode($atts) {
    ob_start();
    ?>
    <div class="ce-feedback-form">
        <div class="ce-step ce-step-1">
            <h3>HOW WAS YOUR EXPERIENCE?</h3>
            <h4>Let us know how we did! Tap the stars below to share your rating.</h4>
            <div class="ce-stars" id="ce-stars">
                <?php for ($i = 1; $i <= 5; $i++) : ?>
                    <span class="ce-star" data-rating="<?php echo esc_attr($i); ?>">★</span>
                <?php endfor; ?>
            </div>
        </div>

        <div class="ce-step ce-step-2">
            <h4>We'd love to hear your feedback</h4>
            <form id="ce-feedback-form" enctype="multipart/form-data">
                <div class="form-field">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" required maxlength="100">
                </div>
                <div class="form-field">
                    <label for="email">Email *</label>
                    <input type="email" id="email" name="email" required maxlength="254">
                </div>
                <div class="form-field">
                    <label for="phone">Phone (optional)</label>
                    <input type="tel" id="phone" name="phone" maxlength="20">
                </div>
                <div class="form-field">
                    <label for="description">Your Feedback (optional, max 2500 characters)</label>
                    <textarea id="description" name="description" rows="4" maxlength="2500"></textarea>
                    <div class="char-count"><span id="char-count">0</span>/2500</div>
                </div>
                <div class="form-field">
                    <label for="attachment">Attachment (optional)</label>
                    <input type="file" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx">
                    <p class="description">Accepted files: JPG, PNG, WebP, PDF, DOC, DOCX (max 5MB)</p>
                </div>
                <input type="hidden" name="rating" id="ce-feedback-rating">
                <button type="submit">Submit Feedback</button>
            </form>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// Handle AJAX form submission with file upload
add_action('wp_ajax_ce_feedback_submit', 'ce_feedback_submit');
add_action('wp_ajax_nopriv_ce_feedback_submit', 'ce_feedback_submit');
function ce_feedback_submit() {
    // Generic error message for users (security: don't expose internal details)
    $generic_error = 'An error occurred while processing your feedback. Please try again later.';
    
    try {
        if (!check_ajax_referer('ce_feedback_nonce', 'nonce', false)) {
            CE_Feedback_Logger::warning('Security check failed in feedback submission', [
                'ip_address' => ce_get_client_ip(),
            ]);
            wp_send_json_error($generic_error);
            return;
        }

        // Initialize validator
        $validator = CE_Feedback_Loader::get_validator();
        
        // Validate input data
        if (!$validator->validate($_POST)) {
            $errors = $validator->get_errors();
            CE_Feedback_Logger::warning('Validation failed', [
                'errors' => array_keys($errors),
                'ip_address' => ce_get_client_ip(),
            ]);
            // Return first validation error (user-friendly)
            $first_error = reset($errors);
            wp_send_json_error($first_error ? $first_error : 'Please check your input and try again.');
            return;
        }
        
        // Get sanitized data
        $data = $validator->get_sanitized_data($_POST);
        
        // Handle file upload if present
        $attachment_path = '';
        if (!empty($_FILES['attachment']['name'])) {
            CE_Feedback_Logger::email_log('File upload attempt started', [
                'file_name' => isset($_FILES['attachment']['name']) ? $_FILES['attachment']['name'] : 'unknown',
                'file_size' => isset($_FILES['attachment']['size']) ? $_FILES['attachment']['size'] : 0,
                'file_type' => isset($_FILES['attachment']['type']) ? $_FILES['attachment']['type'] : 'unknown',
                'error_code' => isset($_FILES['attachment']['error']) ? $_FILES['attachment']['error'] : 'unknown',
            ]);
            
            // Check for upload errors first
            if (isset($_FILES['attachment']['error']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive',
                    UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive',
                    UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
                    UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                    UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                    UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                    UPLOAD_ERR_EXTENSION => 'File upload stopped by extension',
                ];
                $error_msg = isset($upload_errors[$_FILES['attachment']['error']]) 
                    ? $upload_errors[$_FILES['attachment']['error']] 
                    : 'Unknown upload error';
                
                CE_Feedback_Logger::email_log('ERROR: File upload failed - PHP upload error', [
                    'error_code' => $_FILES['attachment']['error'],
                    'error_message' => $error_msg,
                ]);
                wp_send_json_error('File upload failed: ' . $error_msg);
                return;
            }
            
            $file_handler = CE_Feedback_Loader::get_file_handler();
            $attachment_path = $file_handler->process_file($_FILES['attachment']);
            
            if (!$attachment_path) {
                $file_errors = $file_handler->get_errors();
                CE_Feedback_Logger::email_log('ERROR: File upload failed - validation error', [
                    'errors' => $file_errors,
                    'file_name' => isset($_FILES['attachment']['name']) ? $_FILES['attachment']['name'] : 'unknown',
                    'file_size' => isset($_FILES['attachment']['size']) ? $_FILES['attachment']['size'] : 0,
                    'ip_address' => ce_get_client_ip(),
                ]);
                wp_send_json_error('File upload failed: ' . (isset($file_errors[0]) ? $file_errors[0] : 'Please check the file and try again.'));
                return;
            }
            
            CE_Feedback_Logger::email_log('SUCCESS: File uploaded successfully', [
                'file_name' => isset($_FILES['attachment']['name']) ? $_FILES['attachment']['name'] : 'unknown',
                'stored_path' => $attachment_path,
            ]);
        }

        // Rate limiting using transients
        $ip_address = ce_get_client_ip();
        $transient_key = 'ce_feedback_' . md5($ip_address);
        $submissions = get_transient($transient_key);

        if ($submissions && $submissions >= 5) {
            CE_Feedback_Logger::warning('Rate limit exceeded', [
                'ip_address' => $ip_address,
                'submissions' => $submissions,
            ]);
            wp_send_json_error('Too many submissions. Please try again later.');
            return;
        }
        set_transient($transient_key, ($submissions ? $submissions + 1 : 1), HOUR_IN_SECONDS);

        // Store feedback in database first (before email)
        $db_data = [
            'rating' => $data['rating'],
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'description' => $data['description'],
            'attachment_path' => $attachment_path,
            'ip_address' => $ip_address,
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '',
        ];
        
        $feedback_id = CE_Feedback_Database::insert($db_data);
        
        if (!$feedback_id) {
            CE_Feedback_Logger::error('Failed to store feedback in database', [
                'email' => $data['email'],
            ]);
            // Continue anyway - try to send email
        } else {
            CE_Feedback_Logger::info('Feedback stored in database', [
                'feedback_id' => $feedback_id,
            ]);
        }

        // Get admin emails
        $admin_emails = get_option('ce_feedback_email', '');
        CE_Feedback_Logger::email_log('Feedback submission received', [
            'has_admin_emails' => !empty($admin_emails),
            'admin_emails_value' => $admin_emails,
        ]);
        
        if (empty($admin_emails)) {
            CE_Feedback_Logger::email_log('ERROR: No notification emails configured', [
                'settings_page' => admin_url('options-general.php?page=ce-feedback-settings'),
            ]);
            // Still return success to user, but log the issue
            wp_send_json_success(['message' => 'Thank you for your feedback!', 'redirect' => home_url('/')]);
            return;
        }

        $email_array = array_map('trim', explode(',', $admin_emails));
        $valid_emails = array_filter($email_array, 'is_email');
        
        if (empty($valid_emails)) {
            CE_Feedback_Logger::error('No valid email addresses found in configuration');
            // Don't expose this to user - log it and continue
        } else {
            // Prepare email content
            $subject = sprintf('New Customer Feedback - %d Stars', absint($data['rating']));
            $message = "New feedback submission:\n\n";
            $message .= sprintf(
                "Rating: %d stars\nName: %s\nEmail: %s\nPhone: %s\n\nFeedback:\n%s\n\n",
                absint($data['rating']),
                sanitize_text_field($data['name']),
                sanitize_email($data['email']),
                sanitize_text_field($data['phone']),
                sanitize_textarea_field($data['description'])
            );
            $message .= sprintf(
                "Submitted from: %s\nDate: %s",
                esc_url(get_site_url()),
                current_time('mysql')
            );
            if ($feedback_id) {
                $message .= "\nFeedback ID: " . absint($feedback_id);
            }

            // Send email to all configured addresses
            // Set proper From header - this is critical for email delivery
            $from_email = get_option('admin_email');
            $site_name = get_bloginfo('name');
            
            // Ensure we have a valid from email
            if (empty($from_email) || !is_email($from_email)) {
                $from_email = get_option('admin_email');
                if (empty($from_email) || !is_email($from_email)) {
                    $from_email = 'noreply@' . parse_url(get_site_url(), PHP_URL_HOST);
                }
            }
            
            // WordPress wp_mail() expects headers as array, but From header needs special handling
            $headers = array(
                'Content-Type: text/plain; charset=UTF-8',
            );
            
            // Add From header - WordPress may modify this, so we'll also use filters
            $from_header = $site_name . ' <' . $from_email . '>';
            $headers[] = 'From: ' . $from_header;
            
            // Also set WordPress mail from name and email via filters (more reliable)
            add_filter('wp_mail_from', function() use ($from_email) {
                return $from_email;
            });
            add_filter('wp_mail_from_name', function() use ($site_name) {
                return $site_name;
            });
            
            // Add Reply-To header
            if (!empty($data['email']) && is_email($data['email'])) {
                $headers[] = 'Reply-To: ' . sanitize_email($data['email']);
            }
            
            $attachments = $attachment_path ? array($attachment_path) : array();
            
            $email_sent = false;
            $email_errors = [];
            
            foreach ($valid_emails as $admin_email) {
                if (!empty($admin_email)) {
                    // Log email attempt details
                    CE_Feedback_Logger::email_log('Attempting to send feedback email', [
                        'to' => $admin_email,
                        'from' => $from_email,
                        'from_header' => $from_header,
                        'site_name' => $site_name,
                        'subject' => $subject,
                        'headers' => $headers,
                        'has_attachments' => !empty($attachments),
                        'attachment_count' => count($attachments),
                    ]);
                    
                    if (!function_exists('wp_mail')) {
                        $error_msg = 'wp_mail function does not exist';
                        CE_Feedback_Logger::email_log('ERROR: ' . $error_msg, [
                            'to' => $admin_email,
                        ]);
                        $email_errors[] = $error_msg;
                        continue;
                    }
                    
                    // Use wp_mail with proper parameters
                    $mail_sent = wp_mail($admin_email, $subject, $message, $headers, $attachments);
                    
                    if ($mail_sent) {
                        $email_sent = true;
                        CE_Feedback_Logger::email_log('SUCCESS: Email sent successfully', [
                            'to' => $admin_email,
                            'from' => $from_email,
                            'subject' => $subject,
                        ]);
                    } else {
                        // Get PHPMailer error if available
                        global $phpmailer;
                        $error_detail = 'wp_mail returned false';
                        $phpmailer_info = [];
                        
                        if (isset($phpmailer) && is_object($phpmailer)) {
                            if (isset($phpmailer->ErrorInfo) && !empty($phpmailer->ErrorInfo)) {
                                $error_detail = $phpmailer->ErrorInfo;
                            }
                            // Also check for last error
                            if (method_exists($phpmailer, 'getLastError')) {
                                $last_error = $phpmailer->getLastError();
                                if (!empty($last_error)) {
                                    $error_detail = $last_error;
                                }
                            }
                            
                            // Get more PHPMailer details
                            $phpmailer_info = [
                                'SMTPDebug' => isset($phpmailer->SMTPDebug) ? $phpmailer->SMTPDebug : 'N/A',
                                'Host' => isset($phpmailer->Host) ? $phpmailer->Host : 'N/A',
                                'Port' => isset($phpmailer->Port) ? $phpmailer->Port : 'N/A',
                                'SMTPAuth' => isset($phpmailer->SMTPAuth) ? ($phpmailer->SMTPAuth ? 'Yes' : 'No') : 'N/A',
                                'Username' => isset($phpmailer->Username) ? '***' : 'N/A',
                            ];
                        }
                        
                        CE_Feedback_Logger::email_log('ERROR: Failed to send email', [
                            'to' => $admin_email,
                            'from' => $from_email,
                            'error' => $error_detail,
                            'phpmailer_info' => $phpmailer_info,
                            'headers' => $headers,
                        ]);
                        $email_errors[] = $error_detail;
                    }
                }
            }

            if (!$email_sent && !empty($valid_emails)) {
                CE_Feedback_Logger::error('Failed to send email to any configured address', [
                    'errors' => $email_errors,
                    'admin_email' => get_option('admin_email'),
                    'site_url' => get_site_url(),
                ]);
                // Don't expose this to user - feedback is stored in database
                // But log detailed error for admin debugging
            }
        }

        // Don't delete attachment immediately - keep it for database record
        // It will be cleaned up by retention policy or manual deletion

        CE_Feedback_Logger::email_log('Feedback submission completed', [
            'feedback_id' => $feedback_id,
            'email_sent' => $email_sent,
            'email_errors' => $email_errors,
        ]);

        wp_send_json_success(['message' => 'Thank you for your feedback!', 'redirect' => home_url('/')]);
    } catch (Exception $e) {
        CE_Feedback_Logger::error('Exception in feedback submission', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'ip_address' => ce_get_client_ip(),
        ]);
        wp_send_json_error($generic_error);
    }
}

// Test email handler
add_action('admin_post_ce_feedback_test_email', 'ce_feedback_test_email_handler');
function ce_feedback_test_email_handler() {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have permission to perform this action.', 'ce-feedback'));
    }
    
    if (!isset($_POST['ce_feedback_test_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ce_feedback_test_nonce'])), 'ce_feedback_test_email')) {
        wp_die(esc_html__('Security check failed.', 'ce-feedback'));
    }
    
    $admin_emails = get_option('ce_feedback_email', '');
    if (empty($admin_emails)) {
        wp_redirect(add_query_arg(['page' => 'ce-feedback-settings', 'test_email' => 'no_emails'], admin_url('options-general.php')));
        exit;
    }
    
    $email_array = array_map('trim', explode(',', $admin_emails));
    $valid_emails = array_filter($email_array, 'is_email');
    
    if (empty($valid_emails)) {
        wp_redirect(add_query_arg(['page' => 'ce-feedback-settings', 'test_email' => 'invalid'], admin_url('options-general.php')));
        exit;
    }
    
    $from_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = 'Test Email - Customer Feedback Plugin';
    $message = "This is a test email from the Customer Experience Feedback plugin.\n\n";
    $message .= "If you received this email, your email configuration is working correctly.\n\n";
    $message .= "Site: " . get_site_url() . "\n";
    $message .= "Date: " . current_time('mysql') . "\n";
    
    $headers = array('Content-Type: text/plain; charset=UTF-8');
    if (!empty($from_email) && is_email($from_email)) {
        $headers[] = 'From: ' . $site_name . ' <' . $from_email . '>';
    }
    
    $test_sent = false;
    $test_errors = [];
    
    foreach ($valid_emails as $test_email) {
        $result = wp_mail($test_email, $subject, $message, $headers);
        if ($result) {
            $test_sent = true;
            CE_Feedback_Logger::info('Test email sent successfully', [
                'test_email' => $test_email,
            ]);
        } else {
            global $phpmailer;
            $error_detail = 'wp_mail returned false';
            if (isset($phpmailer) && is_object($phpmailer) && isset($phpmailer->ErrorInfo)) {
                $error_detail = $phpmailer->ErrorInfo;
            }
            $test_errors[] = $error_detail;
            CE_Feedback_Logger::error('Test email failed', [
                'test_email' => $test_email,
                'error' => $error_detail,
            ]);
        }
    }
    
    if ($test_sent) {
        wp_redirect(add_query_arg(['page' => 'ce-feedback-settings', 'test_email' => 'success'], admin_url('options-general.php')));
    } else {
        wp_redirect(add_query_arg(['page' => 'ce-feedback-settings', 'test_email' => 'failed', 'errors' => urlencode(implode(', ', $test_errors))], admin_url('options-general.php')));
    }
    exit;
}
