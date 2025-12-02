<?php
/**
 * CE Feedback Logger Class
 * Handles structured logging with sanitized data
 */

if (!defined('ABSPATH')) {
    exit;
}

class CE_Feedback_Logger {
    const LOG_LEVEL_ERROR = 'error';
    const LOG_LEVEL_WARNING = 'warning';
    const LOG_LEVEL_INFO = 'info';
    const LOG_LEVEL_DEBUG = 'debug';
    
    /**
     * Log file path for email debugging
     */
    private static function get_email_log_path() {
        return plugin_dir_path(dirname(__DIR__)) . 'email-debug.log';
    }
    
    /**
     * Write to email log file
     *
     * @param string $level Log level
     * @param string $message Log message
     * @param array $context Additional context data
     * @return void
     */
    private static function write_email_log($level, $message, $context = []) {
        $log_file = self::get_email_log_path();
        $sanitized_context = self::sanitize_context($context);
        
        $log_entry = [
            'timestamp' => current_time('mysql'),
            'level' => $level,
            'message' => sanitize_text_field($message),
            'context' => $sanitized_context,
        ];
        
        $log_message = sprintf(
            "[%s] [%s] %s %s\n",
            $log_entry['timestamp'],
            strtoupper($level),
            $log_entry['message'],
            !empty($sanitized_context) ? json_encode($sanitized_context, JSON_PRETTY_PRINT) : ''
        );
        
        // Write to email log file (always, regardless of WP_DEBUG)
        @file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Log a message with structured data
     *
     * @param string $level Log level
     * @param string $message Log message
     * @param array $context Additional context data (will be sanitized)
     * @return void
     */
    public static function log($level, $message, $context = []) {
        $sanitized_context = self::sanitize_context($context);
        
        $log_entry = [
            'timestamp' => current_time('mysql'),
            'level' => $level,
            'message' => sanitize_text_field($message),
            'context' => $sanitized_context,
        ];
        
        $log_message = sprintf(
            '[%s] CE Feedback [%s]: %s %s',
            $log_entry['timestamp'],
            strtoupper($level),
            $log_entry['message'],
            !empty($sanitized_context) ? json_encode($sanitized_context) : ''
        );
        
        // Write to WordPress error log if WP_DEBUG is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log($log_message);
        }
        
        // Always write email-related logs to email log file
        if (stripos($message, 'email') !== false || 
            (isset($context['admin_email']) || isset($context['from_email']) || isset($context['test_email']))) {
            self::write_email_log($level, $message, $context);
        }
    }
    
    /**
     * Sanitize context data before logging
     *
     * @param array $context Raw context data
     * @return array Sanitized context data
     */
    private static function sanitize_context($context) {
        $sanitized = [];
        
        foreach ($context as $key => $value) {
            $key = sanitize_key($key);
            
            if (is_array($value)) {
                $sanitized[$key] = self::sanitize_context($value);
            } elseif (is_string($value)) {
                // Sanitize sensitive data
                if (in_array($key, ['email', 'admin_email', 'ip_address', 'ip'])) {
                    // Mask email addresses in logs
                    $sanitized[$key] = self::mask_email($value);
                } elseif ($key === 'password' || $key === 'nonce') {
                    // Never log passwords or nonces
                    $sanitized[$key] = '[REDACTED]';
                } else {
                    $sanitized[$key] = sanitize_text_field($value);
                }
            } elseif (is_numeric($value)) {
                $sanitized[$key] = $value;
            } elseif (is_bool($value)) {
                $sanitized[$key] = $value;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Mask email address for logging
     *
     * @param string $email Email address
     * @return string Masked email address
     */
    private static function mask_email($email) {
        if (!is_email($email)) {
            return sanitize_text_field($email);
        }
        
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return '[INVALID_EMAIL]';
        }
        
        $username = $parts[0];
        $domain = $parts[1];
        
        // Mask username but keep first and last character
        if (strlen($username) > 2) {
            $masked_username = substr($username, 0, 1) . str_repeat('*', strlen($username) - 2) . substr($username, -1);
        } else {
            $masked_username = str_repeat('*', strlen($username));
        }
        
        return $masked_username . '@' . $domain;
    }
    
    /**
     * Log error
     *
     * @param string $message Error message
     * @param array $context Additional context
     * @return void
     */
    public static function error($message, $context = []) {
        self::log(self::LOG_LEVEL_ERROR, $message, $context);
        // Always write errors to email log
        self::write_email_log(self::LOG_LEVEL_ERROR, $message, $context);
    }
    
    /**
     * Log warning
     *
     * @param string $message Warning message
     * @param array $context Additional context
     * @return void
     */
    public static function warning($message, $context = []) {
        self::log(self::LOG_LEVEL_WARNING, $message, $context);
    }
    
    /**
     * Log info
     *
     * @param string $message Info message
     * @param array $context Additional context
     * @return void
     */
    public static function info($message, $context = []) {
        self::log(self::LOG_LEVEL_INFO, $message, $context);
    }
    
    /**
     * Log debug
     *
     * @param string $message Debug message
     * @param array $context Additional context
     * @return void
     */
    public static function debug($message, $context = []) {
        self::log(self::LOG_LEVEL_DEBUG, $message, $context);
    }
    
    /**
     * Log email attempt (always logs to email log file)
     *
     * @param string $message Log message
     * @param array $context Additional context
     * @return void
     */
    public static function email_log($message, $context = []) {
        self::write_email_log(self::LOG_LEVEL_INFO, $message, $context);
        // Also log to WordPress error log if WP_DEBUG is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            self::log(self::LOG_LEVEL_INFO, $message, $context);
        }
    }
}

