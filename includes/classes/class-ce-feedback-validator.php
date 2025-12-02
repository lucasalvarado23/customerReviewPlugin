<?php
/**
 * CE Feedback Validator Class
 * Handles all input validation for the feedback form
 */

if (!defined('ABSPATH')) {
    exit;
}

class CE_Feedback_Validator {
    private $errors = [];
    
    // Validation rules
    private $rules = [
        'name' => [
            'max_length' => 100,
            'min_length' => 1,
            'pattern' => '/^[\p{L}\s\'-]+$/u', // Unicode-aware pattern for international names
            'required' => true,
            'sanitize' => 'sanitize_text_field'
        ],
        'email' => [
            'max_length' => 254,
            'min_length' => 3,
            'pattern' => '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/',
            'required' => true,
            'sanitize' => 'sanitize_email'
        ],
        'phone' => [
            'max_length' => 20,
            'min_length' => 0,
            'pattern' => '/^[\+\d\s\(\)-]{0,20}$/', // Stricter phone pattern
            'required' => false,
            'sanitize' => 'sanitize_text_field'
        ],
        'description' => [
            'max_length' => 2500,
            'min_length' => 0,
            'pattern' => null,
            'required' => false,
            'sanitize' => 'sanitize_textarea_field'
        ],
        'rating' => [
            'min' => 1,
            'max' => 5,
            'required' => true,
            'sanitize' => 'intval'
        ]
    ];

    // List of disposable email domains to check against
    private $disposable_domains = [
        'tempmail.com', 'throwawaymail.com', 'mailinator.com'
        // Add more as needed
    ];

    /**
     * Validate all input data
     *
     * @param array $data Input data to validate
     * @return bool Whether validation passed
     */
    public function validate($data) {
        $this->errors = [];
        
        foreach ($this->rules as $field => $rule) {
            $value = isset($data[$field]) ? $data[$field] : '';
            
            // Check if required
            if ($rule['required'] && empty($value)) {
                $this->errors[$field] = sprintf('%s is required', ucfirst($field));
                continue;
            }
            
            // Skip validation if not required and empty
            if (!$rule['required'] && empty($value)) {
                continue;
            }
            
            // Sanitize the value
            $value = call_user_func($rule['sanitize'], $value);
            
            // Check minimum length
            if (isset($rule['min_length']) && strlen($value) < $rule['min_length']) {
                $this->errors[$field] = sprintf('%s must be at least %d characters', ucfirst($field), $rule['min_length']);
                continue;
            }
            
            // Check maximum length
            if (isset($rule['max_length']) && strlen($value) > $rule['max_length']) {
                $this->errors[$field] = sprintf('%s must not exceed %d characters', ucfirst($field), $rule['max_length']);
                continue;
            }
            
            // Check pattern if specified
            if (!empty($rule['pattern']) && !preg_match($rule['pattern'], $value)) {
                $this->errors[$field] = sprintf('%s contains invalid characters', ucfirst($field));
                continue;
            }
            
            // Additional validation: check for null bytes and other dangerous characters
            if (strpos($value, "\x00") !== false) {
                $this->errors[$field] = sprintf('%s contains invalid characters', ucfirst($field));
                continue;
            }
            
            // Special validation for email
            if ($field === 'email') {
                if (!$this->validate_email($value)) {
                    $this->errors[$field] = 'Invalid email address';
                }
            }
            
            // Special validation for rating
            if ($field === 'rating') {
                if (!is_numeric($value) || $value < $rule['min'] || $value > $rule['max']) {
                    $this->errors[$field] = sprintf('Rating must be between %d and %d', $rule['min'], $rule['max']);
                }
            }
        }
        
        return empty($this->errors);
    }

    /**
     * Validate email address
     *
     * @param string $email Email to validate
     * @return bool Whether email is valid
     */
    private function validate_email($email) {
        if (!is_email($email)) {
            return false;
        }
        
        // Check for disposable email domains
        $domain = substr(strrchr($email, "@"), 1);
        if (in_array($domain, $this->disposable_domains)) {
            $this->errors['email'] = 'Disposable email addresses are not allowed';
            return false;
        }
        
        return true;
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
     * Get sanitized data
     *
     * @param array $data Raw input data
     * @return array Sanitized data
     */
    public function get_sanitized_data($data) {
        $sanitized = [];
        
        foreach ($this->rules as $field => $rule) {
            if (isset($data[$field])) {
                $sanitized[$field] = call_user_func($rule['sanitize'], $data[$field]);
            } else {
                // Set default values for missing fields
                $sanitized[$field] = '';
            }
        }
        
        return $sanitized;
    }
} 