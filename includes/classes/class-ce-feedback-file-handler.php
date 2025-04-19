<?php
/**
 * CE Feedback File Handler Class
 * Handles secure file uploads and validation
 */

if (!defined('ABSPATH')) {
    exit;
}

class CE_Feedback_File_Handler {
    private $upload_dir;
    private $errors = [];
    
    // File validation rules
    private $rules = [
        'max_size' => 5242880, // 5MB
        'allowed_types' => [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document']
        ]
    ];

    /**
     * Constructor
     */
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->upload_dir = $upload_dir['basedir'] . '/ce-feedback';
        $this->ensure_upload_directory();
    }

    /**
     * Ensure upload directory exists and is secure
     */
    private function ensure_upload_directory() {
        if (!file_exists($this->upload_dir)) {
            wp_mkdir_p($this->upload_dir);
            
            // Create .htaccess to prevent direct access
            $htaccess = $this->upload_dir . '/.htaccess';
            if (!file_exists($htaccess)) {
                $content = "deny from all\n";
                file_put_contents($htaccess, $content);
            }
            
            // Create index.php to prevent directory listing
            $index = $this->upload_dir . '/index.php';
            if (!file_exists($index)) {
                $content = "<?php\n// Silence is golden.";
                file_put_contents($index, $content);
            }
        }
    }

    /**
     * Validate uploaded file
     *
     * @param array $file File data from $_FILES
     * @return bool Whether file is valid
     */
    public function validate_file($file) {
        $this->errors = [];
        
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            $this->errors[] = 'No file was uploaded';
            return false;
        }
        
        // Check file size
        if ($file['size'] > $this->rules['max_size']) {
            $this->errors[] = sprintf('File size exceeds maximum limit of %dMB', $this->rules['max_size'] / 1048576);
            return false;
        }
        
        // Get file extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        // Check if extension is allowed
        if (!array_key_exists($ext, $this->rules['allowed_types'])) {
            $this->errors[] = 'File type not allowed';
            return false;
        }
        
        // Verify MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        if (!in_array($mime_type, $this->rules['allowed_types'][$ext])) {
            $this->errors[] = 'Invalid file type';
            return false;
        }
        
        // Additional security checks
        if (!$this->perform_security_checks($file)) {
            return false;
        }
        
        return true;
    }

    /**
     * Perform additional security checks on file
     *
     * @param array $file File data
     * @return bool Whether file passed security checks
     */
    private function perform_security_checks($file) {
        // Check for PHP code in file content
        $content = file_get_contents($file['tmp_name']);
        if (preg_match('/<\?php/i', $content) || preg_match('/<\?=/i', $content)) {
            $this->errors[] = 'File contains PHP code';
            return false;
        }
        
        // Check for executable content
        if (preg_match('/^#!.*\n/', $content)) {
            $this->errors[] = 'File appears to be executable';
            return false;
        }
        
        return true;
    }

    /**
     * Process and store uploaded file
     *
     * @param array $file File data from $_FILES
     * @return string|false Path to stored file or false on failure
     */
    public function process_file($file) {
        if (!$this->validate_file($file)) {
            return false;
        }
        
        // Generate secure filename
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = wp_generate_password(32, false) . '.' . $ext;
        $filepath = $this->upload_dir . '/' . $filename;
        
        // Use WordPress's upload handling
        $upload = wp_handle_upload($file, array('test_form' => false));
        
        if (isset($upload['error'])) {
            $this->errors[] = $upload['error'];
            return false;
        }
        
        if (!isset($upload['file'])) {
            $this->errors[] = 'Failed to store file';
            return false;
        }
        
        // Move file to secure location
        if (!rename($upload['file'], $filepath)) {
            $this->errors[] = 'Failed to move file to secure location';
            return false;
        }
        
        // Set proper permissions
        chmod($filepath, 0644);
        
        return $filepath;
    }

    /**
     * Get validation errors
     *
     * @return array Array of validation errors
     */
    public function get_errors() {
        return $this->errors;
    }

    /**
     * Clean up temporary files
     */
    public function cleanup() {
        // Remove files older than 24 hours
        $files = glob($this->upload_dir . '/*');
        $now = time();
        
        foreach ($files as $file) {
            if (is_file($file)) {
                if ($now - filemtime($file) >= 86400) {
                    unlink($file);
                }
            }
        }
    }
} 