<?php
/**
 * CE Feedback Loader Class
 * Handles loading of plugin classes and dependencies
 */

if (!defined('ABSPATH')) {
    exit;
}

class CE_Feedback_Loader {
    /**
     * Initialize the plugin
     */
    public static function init() {
        // Load required files
        self::load_files();
        
        // Initialize classes
        self::init_classes();
    }

    /**
     * Load required files
     */
    private static function load_files() {
        // Load classes
        require_once plugin_dir_path(__FILE__) . 'classes/class-ce-feedback-validator.php';
        require_once plugin_dir_path(__FILE__) . 'classes/class-ce-feedback-file-handler.php';
        require_once plugin_dir_path(__FILE__) . 'classes/class-ce-feedback-logger.php';
        require_once plugin_dir_path(__FILE__) . 'classes/class-ce-feedback-database.php';
    }

    /**
     * Initialize classes
     */
    private static function init_classes() {
        // Initialize file handler
        global $ce_feedback_file_handler;
        $ce_feedback_file_handler = new CE_Feedback_File_Handler();
        
        // Create database table on activation
        CE_Feedback_Database::create_table();
        
        // Schedule cleanup
        if (!wp_next_scheduled('ce_feedback_cleanup')) {
            wp_schedule_event(time(), 'daily', 'ce_feedback_cleanup');
        }
    }

    /**
     * Cleanup hook callback
     */
    public static function cleanup() {
        global $ce_feedback_file_handler;
        if ($ce_feedback_file_handler) {
            $ce_feedback_file_handler->cleanup();
        }
    }
    
    /**
     * Get file handler instance
     * 
     * @return CE_Feedback_File_Handler
     */
    public static function get_file_handler() {
        global $ce_feedback_file_handler;
        if (!isset($ce_feedback_file_handler)) {
            $ce_feedback_file_handler = new CE_Feedback_File_Handler();
        }
        return $ce_feedback_file_handler;
    }
    
    /**
     * Get validator instance
     * 
     * @return CE_Feedback_Validator
     */
    public static function get_validator() {
        return new CE_Feedback_Validator();
    }
} 