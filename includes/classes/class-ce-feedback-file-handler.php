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
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document']
        ],
        // Magic bytes (file signatures) for validation
        'magic_bytes' => [
            'jpg' => ['FFD8FF'],
            'jpeg' => ['FFD8FF'],
            'png' => ['89504E47'],
            'webp' => ['52494646'], // WebP files start with RIFF, but we'll check more specifically
            'pdf' => ['255044462D'],
            'doc' => ['D0CF11E0A1B11AE1'], // Old MS Office format
            'docx' => ['504B0304'], // ZIP signature (DOCX is a ZIP file)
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
        
        // Log validation start
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('File validation started', [
                'file_name' => isset($file['name']) ? $file['name'] : 'unknown',
                'file_size' => isset($file['size']) ? $file['size'] : 0,
            ]);
        }
        
        // Check if file was uploaded
        if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
            $this->errors[] = 'No file was uploaded';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validation failed: No file uploaded');
            }
            return false;
        }
        
        // Check file size before processing
        if (!isset($file['size']) || $file['size'] <= 0) {
            $this->errors[] = 'Invalid file size';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validation failed: Invalid file size', [
                    'size' => isset($file['size']) ? $file['size'] : 'not set',
                ]);
            }
            return false;
        }
        
        if ($file['size'] > $this->rules['max_size']) {
            $this->errors[] = sprintf('File size exceeds maximum limit of %dMB', $this->rules['max_size'] / 1048576);
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validation failed: File too large', [
                    'file_size' => $file['size'],
                    'max_size' => $this->rules['max_size'],
                ]);
            }
            return false;
        }
        
        // Get file extension
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('File extension detected', [
                'extension' => $ext,
                'file_name' => $file['name'],
            ]);
        }
        
        // Check if extension is allowed
        if (!array_key_exists($ext, $this->rules['allowed_types'])) {
            $this->errors[] = 'File type not allowed';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validation failed: Extension not allowed', [
                    'extension' => $ext,
                    'allowed_types' => array_keys($this->rules['allowed_types']),
                ]);
            }
            return false;
        }
        
        // For images, use getimagesize() first (more reliable for images)
        // Then verify magic bytes as secondary check
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validating image file', ['extension' => $ext]);
            }
            
            if (!$this->validate_image($file['tmp_name'], $ext)) {
                $this->errors[] = 'Invalid image file';
                if (class_exists('CE_Feedback_Logger')) {
                    CE_Feedback_Logger::email_log('Validation failed: getimagesize() failed', [
                        'extension' => $ext,
                        'file_path' => $file['tmp_name'],
                    ]);
                }
                return false;
            }
            
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Image validation passed (getimagesize)', ['extension' => $ext]);
            }
            
            // If getimagesize() passes, we can trust it for images
            // Still do magic bytes check but be lenient
            if (!$this->validate_magic_bytes($file['tmp_name'], $ext)) {
                // Log but don't fail - getimagesize() is more reliable for images
                // Only fail if it's clearly not the right type
                $handle = @fopen($file['tmp_name'], 'rb');
                if ($handle) {
                    $first_bytes = fread($handle, 12); // Read more bytes for WebP
                    fclose($handle);
                    $hex = strtoupper(bin2hex($first_bytes));
                    
                    if (class_exists('CE_Feedback_Logger')) {
                        CE_Feedback_Logger::email_log('Magic bytes check failed, checking signature manually', [
                            'extension' => $ext,
                            'hex_signature' => substr($hex, 0, 20),
                        ]);
                    }
                    
                    // If it doesn't start with expected signature at all, fail
                    if ($ext === 'jpeg' || $ext === 'jpg') {
                        if (substr($hex, 0, 4) !== 'FFD8') {
                            $this->errors[] = 'Invalid file signature - not a valid JPEG';
                            if (class_exists('CE_Feedback_Logger')) {
                                CE_Feedback_Logger::email_log('Validation failed: JPEG signature mismatch', [
                                    'expected' => 'FFD8',
                                    'got' => substr($hex, 0, 4),
                                ]);
                            }
                            return false;
                        }
                    } elseif ($ext === 'png') {
                        if (substr($hex, 0, 16) !== '89504E470D0A1A0A') {
                            $this->errors[] = 'Invalid file signature - not a valid PNG';
                            if (class_exists('CE_Feedback_Logger')) {
                                CE_Feedback_Logger::email_log('Validation failed: PNG signature mismatch', [
                                    'expected' => '89504E470D0A1A0A',
                                    'got' => substr($hex, 0, 16),
                                ]);
                            }
                            return false;
                        }
                    } elseif ($ext === 'webp') {
                        // WebP files: RIFF....WEBP
                        // Check for RIFF at start and WEBP at position 8
                        if (substr($hex, 0, 8) !== '52494646' || substr($hex, 16, 8) !== '57454250') {
                            $this->errors[] = 'Invalid file signature - not a valid WebP';
                            if (class_exists('CE_Feedback_Logger')) {
                                CE_Feedback_Logger::email_log('Validation failed: WebP signature mismatch', [
                                    'expected_riff' => '52494646',
                                    'got_riff' => substr($hex, 0, 8),
                                    'expected_webp' => '57454250',
                                    'got_webp' => substr($hex, 16, 8),
                                ]);
                            }
                            return false;
                        }
                    }
                }
            }
        } else {
            // For non-images, verify magic bytes strictly
            if (!$this->validate_magic_bytes($file['tmp_name'], $ext)) {
                $this->errors[] = 'Invalid file signature';
                if (class_exists('CE_Feedback_Logger')) {
                    CE_Feedback_Logger::email_log('Validation failed: Magic bytes check failed', [
                        'extension' => $ext,
                    ]);
                }
                return false;
            }
        }
        
        // Verify MIME type
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('MIME type check', [
                    'detected_mime' => $mime_type,
                    'expected_mimes' => $this->rules['allowed_types'][$ext],
                ]);
            }
            
            if (!in_array($mime_type, $this->rules['allowed_types'][$ext])) {
                $this->errors[] = 'Invalid file type';
                if (class_exists('CE_Feedback_Logger')) {
                    CE_Feedback_Logger::email_log('Validation failed: MIME type mismatch', [
                        'detected' => $mime_type,
                        'expected' => $this->rules['allowed_types'][$ext],
                    ]);
                }
                return false;
            }
        }
        
        // Additional security checks
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('Running security checks');
        }
        
        if (!$this->perform_security_checks($file)) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Validation failed: Security checks failed', [
                    'errors' => $this->errors,
                ]);
            }
            return false;
        }
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('File validation passed successfully', [
                'file_name' => $file['name'],
                'extension' => $ext,
            ]);
        }
        
        return true;
    }

    /**
     * Validate magic bytes (file signature)
     *
     * @param string $file_path Path to file
     * @param string $ext File extension
     * @return bool Whether magic bytes match
     */
    private function validate_magic_bytes($file_path, $ext) {
        if (!isset($this->rules['magic_bytes'][$ext])) {
            return false;
        }
        
        $handle = @fopen($file_path, 'rb');
        if (!$handle) {
            return false;
        }
        
        // Read first bytes (up to 20 bytes should be enough for all signatures)
        $bytes = fread($handle, 20);
        fclose($handle);
        
        if ($bytes === false || strlen($bytes) < 3) {
            return false;
        }
        
        // Convert to hex string (uppercase for comparison)
        $hex = strtoupper(bin2hex($bytes));
        
        // Check against allowed magic bytes
        $allowed_signatures = $this->rules['magic_bytes'][$ext];
        foreach ($allowed_signatures as $signature) {
            $signature_upper = strtoupper($signature);
            
            // For DOCX, check if it starts with ZIP signature (DOCX is a ZIP archive)
            if ($ext === 'docx' && strpos($hex, $signature_upper) === 0) {
                return true;
            }
            
            // For JPEG/JPG, be more lenient - check if signature appears at the start
            // JPEG files start with FFD8FF, but sometimes there can be variations
            if (in_array($ext, ['jpg', 'jpeg'])) {
                // Check if it starts with FFD8 (JPEG SOI marker)
                // This is the standard JPEG file signature
                if (substr($hex, 0, 4) === 'FFD8') {
                    return true;
                }
            }
            
            // For PNG, check exact signature
            if ($ext === 'png' && substr($hex, 0, strlen($signature_upper)) === $signature_upper) {
                return true;
            }
            
            // For WebP, check for RIFF header and WEBP identifier
            if ($ext === 'webp') {
                // WebP format: RIFF (4 bytes) + file size (4 bytes) + WEBP (4 bytes)
                // Check for RIFF at start and WEBP at byte 8 (position 16 in hex)
                if (strlen($hex) >= 24 && substr($hex, 0, 8) === '52494646' && substr($hex, 16, 8) === '57454250') {
                    return true;
                }
            }
            
            // For PDF and DOC, check if hex starts with signature
            if (in_array($ext, ['pdf', 'doc']) && strpos($hex, $signature_upper) === 0) {
                return true;
            }
        }
        
        // Log the actual hex for debugging if validation fails
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('Magic bytes validation failed', [
                'file_extension' => $ext,
                'expected_signatures' => $allowed_signatures,
                'actual_hex' => substr($hex, 0, 20), // First 20 hex chars
            ]);
        }
        
        return false;
    }
    
    /**
     * Validate image file using getimagesize()
     *
     * @param string $file_path Path to image file
     * @param string $ext File extension
     * @return bool Whether image is valid
     */
    private function validate_image($file_path, $ext = '') {
        if (!function_exists('getimagesize')) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('getimagesize() function not available');
            }
            // If getimagesize doesn't exist, fall back to magic bytes for WebP
            if ($ext === 'webp') {
                return $this->validate_magic_bytes($file_path, $ext);
            }
            return true; // If function doesn't exist, skip this check
        }
        
        $image_info = @getimagesize($file_path);
        
        if ($image_info === false) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('getimagesize() returned false', [
                    'extension' => $ext,
                    'file_path' => $file_path,
                    'file_exists' => file_exists($file_path),
                ]);
            }
            // For WebP, getimagesize might not work on older PHP versions
            // Fall back to magic bytes validation
            if ($ext === 'webp') {
                return $this->validate_magic_bytes($file_path, $ext);
            }
            return false;
        }
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('getimagesize() succeeded', [
                'width' => isset($image_info[0]) ? $image_info[0] : 'N/A',
                'height' => isset($image_info[1]) ? $image_info[1] : 'N/A',
                'type' => isset($image_info[2]) ? $image_info[2] : 'N/A',
                'mime' => isset($image_info['mime']) ? $image_info['mime'] : 'N/A',
            ]);
        }
        
        // Verify it's actually an image
        $allowed_image_types = [
            IMAGETYPE_JPEG,
            IMAGETYPE_PNG,
            // IMAGETYPE_WEBP is available in PHP 7.1+
            defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : null
        ];
        
        // Remove null values
        $allowed_image_types = array_filter($allowed_image_types, function($type) {
            return $type !== null;
        });
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('Checking image type', [
                'detected_type' => isset($image_info[2]) ? $image_info[2] : 'N/A',
                'allowed_types' => $allowed_image_types,
                'has_webp_support' => defined('IMAGETYPE_WEBP'),
            ]);
        }
        
        if (!in_array($image_info[2], $allowed_image_types)) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Image type not in allowed list', [
                    'detected_type' => isset($image_info[2]) ? $image_info[2] : 'N/A',
                    'extension' => $ext,
                ]);
            }
            // If WebP constant doesn't exist but file extension is webp, check magic bytes
            if ($ext === 'webp' && !defined('IMAGETYPE_WEBP')) {
                return $this->validate_magic_bytes($file_path, $ext);
            }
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
        // Get file extension to determine if it's an image
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $is_image = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
        
        // For images, only check first 1KB for PHP code (images are binary and can contain null bytes)
        // For other files, check first 10KB
        $check_size = $is_image ? 1024 : 10240;
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('Performing security checks', [
                'extension' => $ext,
                'is_image' => $is_image,
                'check_size' => $check_size,
            ]);
        }
        
        $handle = @fopen($file['tmp_name'], 'rb');
        if (!$handle) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Security check failed: Cannot open file');
            }
            return false;
        }
        
        // Read only a portion of the file for security checks (not the entire file)
        $content = fread($handle, $check_size);
        fclose($handle);
        
        if ($content === false) {
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Security check failed: Cannot read file');
            }
            return false;
        }
        
        // Check for PHP code in file content (only in first portion)
        if (preg_match('/<\?php/i', $content) || preg_match('/<\?=/i', $content)) {
            $this->errors[] = 'File contains PHP code';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Security check failed: PHP code detected');
            }
            return false;
        }
        
        // Check for executable content (shebang)
        if (preg_match('/^#!.*\n/', $content)) {
            $this->errors[] = 'File appears to be executable';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Security check failed: Executable content detected');
            }
            return false;
        }
        
        // Check for null bytes ONLY for non-image files
        // Images are binary files and can legitimately contain null bytes
        if (!$is_image && strpos($content, "\x00") !== false) {
            $this->errors[] = 'File contains invalid characters';
            if (class_exists('CE_Feedback_Logger')) {
                CE_Feedback_Logger::email_log('Security check failed: Null bytes detected in non-image file');
            }
            return false;
        }
        
        if (class_exists('CE_Feedback_Logger')) {
            CE_Feedback_Logger::email_log('Security checks passed');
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