<?php
/**
 * CE Feedback Database Class
 * Handles database operations for storing feedback
 */

if (!defined('ABSPATH')) {
    exit;
}

class CE_Feedback_Database {
    const TABLE_NAME = 'ce_feedback';
    const DB_VERSION = '1.0';
    
    /**
     * Create database table
     *
     * @return void
     */
    public static function create_table() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            rating tinyint(1) NOT NULL,
            name varchar(100) NOT NULL,
            email varchar(254) NOT NULL,
            phone varchar(20) DEFAULT NULL,
            description text DEFAULT NULL,
            attachment_path varchar(255) DEFAULT NULL,
            ip_address varchar(45) DEFAULT NULL,
            user_agent text DEFAULT NULL,
            submitted_at datetime DEFAULT CURRENT_TIMESTAMP,
            deleted_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_email (email),
            KEY idx_rating (rating),
            KEY idx_submitted_at (submitted_at),
            KEY idx_deleted_at (deleted_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        update_option('ce_feedback_db_version', self::DB_VERSION);
    }
    
    /**
     * Insert feedback into database
     *
     * @param array $data Feedback data
     * @return int|false Insert ID or false on failure
     */
    public static function insert($data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        
        $insert_data = [
            'rating' => absint($data['rating']),
            'name' => sanitize_text_field($data['name']),
            'email' => sanitize_email($data['email']),
            'phone' => !empty($data['phone']) ? sanitize_text_field($data['phone']) : null,
            'description' => !empty($data['description']) ? sanitize_textarea_field($data['description']) : null,
            'attachment_path' => !empty($data['attachment_path']) ? sanitize_text_field($data['attachment_path']) : null,
            'ip_address' => !empty($data['ip_address']) ? sanitize_text_field($data['ip_address']) : null,
            'user_agent' => !empty($data['user_agent']) ? sanitize_text_field($data['user_agent']) : null,
            'submitted_at' => current_time('mysql'),
        ];
        
        $result = $wpdb->insert($table_name, $insert_data);
        
        if ($result === false) {
            CE_Feedback_Logger::error('Failed to insert feedback into database', [
                'wpdb_error' => $wpdb->last_error,
                'data_keys' => array_keys($insert_data),
            ]);
            return false;
        }
        
        return $wpdb->insert_id;
    }
    
    /**
     * Get feedback by ID
     *
     * @param int $id Feedback ID
     * @return object|null Feedback object or null
     */
    public static function get_by_id($id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $id = absint($id);
        
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE id = %d AND deleted_at IS NULL",
            $id
        ));
        
        return $result;
    }
    
    /**
     * Get feedback by email
     *
     * @param string $email Email address
     * @return array Array of feedback objects
     */
    public static function get_by_email($email) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $email = sanitize_email($email);
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE email = %s AND deleted_at IS NULL ORDER BY submitted_at DESC",
            $email
        ));
        
        return $results ? $results : [];
    }
    
    /**
     * Soft delete feedback (for GDPR compliance)
     *
     * @param int $id Feedback ID
     * @return bool Success status
     */
    public static function delete($id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $id = absint($id);
        
        $result = $wpdb->update(
            $table_name,
            ['deleted_at' => current_time('mysql')],
            ['id' => $id],
            ['%s'],
            ['%d']
        );
        
        return $result !== false;
    }
    
    /**
     * Permanently delete feedback
     *
     * @param int $id Feedback ID
     * @return bool Success status
     */
    public static function permanent_delete($id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $id = absint($id);
        
        // Get attachment path before deletion
        $feedback = self::get_by_id($id);
        if ($feedback && $feedback->attachment_path && file_exists($feedback->attachment_path)) {
            @unlink($feedback->attachment_path);
        }
        
        $result = $wpdb->delete($table_name, ['id' => $id], ['%d']);
        
        return $result !== false;
    }
    
    /**
     * Export user data (GDPR)
     *
     * @param string $email Email address
     * @return array Array of feedback data
     */
    public static function export_user_data($email) {
        $feedbacks = self::get_by_email($email);
        
        $export_data = [];
        foreach ($feedbacks as $feedback) {
            $export_data[] = [
                'id' => $feedback->id,
                'rating' => $feedback->rating,
                'name' => $feedback->name,
                'email' => $feedback->email,
                'phone' => $feedback->phone,
                'description' => $feedback->description,
                'submitted_at' => $feedback->submitted_at,
            ];
        }
        
        return $export_data;
    }
    
    /**
     * Delete user data (GDPR)
     *
     * @param string $email Email address
     * @return int Number of records deleted
     */
    public static function delete_user_data($email) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $email = sanitize_email($email);
        
        // Get all feedbacks for this email to delete attachments
        $feedbacks = $wpdb->get_results($wpdb->prepare(
            "SELECT id, attachment_path FROM $table_name WHERE email = %s AND deleted_at IS NULL",
            $email
        ));
        
        foreach ($feedbacks as $feedback) {
            if ($feedback->attachment_path && file_exists($feedback->attachment_path)) {
                @unlink($feedback->attachment_path);
            }
        }
        
        $result = $wpdb->update(
            $table_name,
            ['deleted_at' => current_time('mysql')],
            ['email' => $email, 'deleted_at' => null],
            ['%s'],
            ['%s']
        );
        
        return $result !== false ? $result : 0;
    }
    
    /**
     * Clean up old feedback based on retention policy
     *
     * @param int $days Number of days to retain
     * @return int Number of records cleaned up
     */
    public static function cleanup_old_feedback($days = 365) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $days = absint($days);
        
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        // Get old feedbacks to delete attachments
        $old_feedbacks = $wpdb->get_results($wpdb->prepare(
            "SELECT id, attachment_path FROM $table_name WHERE submitted_at < %s AND deleted_at IS NULL",
            $cutoff_date
        ));
        
        foreach ($old_feedbacks as $feedback) {
            if ($feedback->attachment_path && file_exists($feedback->attachment_path)) {
                @unlink($feedback->attachment_path);
            }
        }
        
        // Use direct query for date comparison
        $result = $wpdb->query($wpdb->prepare(
            "UPDATE $table_name SET deleted_at = %s WHERE submitted_at < %s AND deleted_at IS NULL",
            current_time('mysql'),
            $cutoff_date
        ));
        
        return $result !== false ? $result : 0;
    }
    
    /**
     * Get all feedback (for admin)
     *
     * @param int $limit Limit number of results
     * @param int $offset Offset for pagination
     * @return array Array of feedback objects
     */
    public static function get_all($limit = 50, $offset = 0) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        $limit = absint($limit);
        $offset = absint($offset);
        
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE deleted_at IS NULL ORDER BY submitted_at DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        ));
        
        return $results ? $results : [];
    }
    
    /**
     * Get count of feedback
     *
     * @return int Count of feedback
     */
    public static function get_count() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . self::TABLE_NAME;
        
        $count = $wpdb->get_var(
            "SELECT COUNT(*) FROM $table_name WHERE deleted_at IS NULL"
        );
        
        return absint($count);
    }
}

