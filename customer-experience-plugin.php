<?php
/*
Plugin Name: Customer Experience Feedback
Description: Allows customers to rate their experience, collects optional details, and sends the feedback via email. Redirects on 4-5 stars if URLs are provided.
Version: 5.5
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
        'max_chars' => 2500,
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
    if (isset($_POST['ce_feedback_settings_save'])) {
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'ce_feedback_settings')) {
            wp_die('Security check failed');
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
        
        echo '<div class="updated"><p>Settings saved!</p></div>';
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
                    <input type="file" id="attachment" name="attachment" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">
                    <p class="description">Accepted files: JPG, PNG, PDF, DOC, DOCX (max 5MB)</p>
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
    try {
        if (!check_ajax_referer('ce_feedback_nonce', 'nonce', false)) {
            throw new Exception('Security check failed');
        }

        // Initialize validator
        $validator = CE_Feedback_Loader::get_validator();
        
        // Validate input data
        if (!$validator->validate($_POST)) {
            throw new Exception(implode(', ', $validator->get_errors()));
        }
        
        // Get sanitized data
        $data = $validator->get_sanitized_data($_POST);
        
        // Handle file upload if present
        $attachment_path = '';
        if (!empty($_FILES['attachment']['name'])) {
            $file_handler = CE_Feedback_Loader::get_file_handler();
            $attachment_path = $file_handler->process_file($_FILES['attachment']);
            
            if (!$attachment_path) {
                throw new Exception(implode(', ', $file_handler->get_errors()));
            }
        }

        // Rate limiting using transients
        $ip_address = ce_get_client_ip();
        $transient_key = 'ce_feedback_' . md5($ip_address);
        $submissions = get_transient($transient_key);

        if ($submissions && $submissions >= 5) {
            throw new Exception('Too many submissions. Please try again later.');
        }
        set_transient($transient_key, ($submissions ? $submissions + 1 : 1), HOUR_IN_SECONDS);

        // Get admin emails
        $admin_emails = get_option('ce_feedback_email', '');
        if (empty($admin_emails)) {
            error_log('CE Feedback: No notification emails configured');
            throw new Exception('No notification emails configured. Please contact the administrator.');
        }

        $email_array = array_map('trim', explode(',', $admin_emails));
        $valid_emails = array_filter($email_array, 'is_email');
        
        if (empty($valid_emails)) {
            error_log('CE Feedback: No valid email addresses found in configuration');
            throw new Exception('No valid email addresses configured. Please contact the administrator.');
        }
        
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

        // Send email to all configured addresses
        $headers = array('Content-Type: text/plain; charset=UTF-8');
        $attachments = $attachment_path ? array($attachment_path) : array();
        
        $email_sent = false;
        foreach ($valid_emails as $admin_email) {
            if (!empty($admin_email)) {
                error_log("CE Feedback: Attempting to send email to {$admin_email}");
                
                // Add debugging information
                error_log("CE Feedback: Email configuration - From: " . get_option('admin_email'));
                error_log("CE Feedback: Email subject: " . $subject);
                error_log("CE Feedback: Email headers: " . print_r($headers, true));
                
                // Test mail function
                if (!function_exists('wp_mail')) {
                    error_log("CE Feedback: wp_mail function does not exist");
                    throw new Exception('WordPress mail function is not available');
                }
                
                $mail_sent = wp_mail($admin_email, $subject, $message, $headers, $attachments);
                if ($mail_sent) {
                    $email_sent = true;
                    error_log("CE Feedback: Successfully sent email to {$admin_email}");
                } else {
                    error_log("CE Feedback: Failed to send notification email to {$admin_email}");
                    // Add more detailed error information
                    global $phpmailer;
                    if (isset($phpmailer) && is_wp_error($phpmailer->ErrorInfo)) {
                        error_log("CE Feedback: PHPMailer error: " . $phpmailer->ErrorInfo);
                    }
                }
            }
        }

        if (!$email_sent) {
            error_log('CE Feedback: Failed to send email to any configured address');
            throw new Exception('Failed to send notification email. Please contact the administrator.');
        }

        // Clean up uploaded file after sending
        if ($attachment_path && file_exists($attachment_path)) {
            unlink($attachment_path);
        }

        wp_send_json_success('Thank you for your feedback!');
    } catch (Exception $e) {
        error_log('CE Feedback Error: ' . $e->getMessage());
        wp_send_json_error($e->getMessage());
    }
}
