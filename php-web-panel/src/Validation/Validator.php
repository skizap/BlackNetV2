<?php
/**
 * BlackNet v2 - Validator
 *
 * Input validation with security features
 */

namespace BlackNet\Validation;

use Exception;

class Validator
{
    /** @var array */
    private array $rules = [];

    /** @var array */
    private array $data = [];

    /** @var array */
    private array $errors = [];

    /** @var array */
    private array $customMessages = [];

    /** @var string */
    private string $currentField = '';

    /**
     * Validate data against rules
     */
    public function validate($value, string $rule, array $params = []): bool
    {
        $this->currentField = '';

        // Handle multiple rules
        if (strpos($rule, '|') !== false) {
            $rules = explode('|', $rule);
            foreach ($rules as $singleRule) {
                if (!$this->validateRule($value, $singleRule, $params)) {
                    return false;
                }
            }
            return true;
        }

        return $this->validateRule($value, $rule, $params);
    }

    /**
     * Validate single rule
     */
    private function validateRule($value, string $rule, array $params = []): bool
    {
        // Parse rule and parameters
        [$ruleName, $ruleParams] = $this->parseRule($rule);
        $ruleParams = array_merge($ruleParams, $params);

        // Get validation method
        $method = 'validate' . ucfirst($ruleName);

        if (!method_exists($this, $method)) {
            throw new Exception("Validation rule '{$ruleName}' does not exist");
        }

        return $this->$method($value, ...$ruleParams);
    }

    /**
     * Parse rule string
     */
    private function parseRule(string $rule): array
    {
        if (strpos($rule, ':') === false) {
            return [$rule, []];
        }

        [$ruleName, $paramString] = explode(':', $rule, 2);
        $params = explode(',', $paramString);

        return [$ruleName, $params];
    }

    /**
     * Required validation
     */
    public function validateRequired($value): bool
    {
        if ($value === null || $value === '') {
            $this->addError('required', 'This field is required');
            return false;
        }

        if (is_array($value) && empty($value)) {
            $this->addError('required', 'This field is required');
            return false;
        }

        return true;
    }

    /**
     * Email validation
     */
    public function validateEmail($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->addError('email', 'Please enter a valid email address');
            return false;
        }

        return true;
    }

    /**
     * Minimum length validation
     */
    public function validateMin($value, int $min): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (strlen($value) < $min) {
            $this->addError('min', "This field must be at least {$min} characters");
            return false;
        }

        return true;
    }

    /**
     * Maximum length validation
     */
    public function validateMax($value, int $max): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (strlen($value) > $max) {
            $this->addError('max', "This field must not exceed {$max} characters");
            return false;
        }

        return true;
    }

    /**
     * Numeric validation
     */
    public function validateNumeric($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!is_numeric($value)) {
            $this->addError('numeric', 'This field must be a number');
            return false;
        }

        return true;
    }

    /**
     * Integer validation
     */
    public function validateInteger($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!filter_var($value, FILTER_VALIDATE_INT)) {
            $this->addError('integer', 'This field must be an integer');
            return false;
        }

        return true;
    }

    /**
     * URL validation
     */
    public function validateUrl($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!filter_var($value, FILTER_VALIDATE_URL)) {
            $this->addError('url', 'Please enter a valid URL');
            return false;
        }

        return true;
    }

    /**
     * IP address validation
     */
    public function validateIp($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!filter_var($value, FILTER_VALIDATE_IP)) {
            $this->addError('ip', 'Please enter a valid IP address');
            return false;
        }

        return true;
    }

    /**
     * Alpha validation
     */
    public function validateAlpha($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!preg_match('/^[a-zA-Z]+$/', $value)) {
            $this->addError('alpha', 'This field must contain only letters');
            return false;
        }

        return true;
    }

    /**
     * Alpha-numeric validation
     */
    public function validateAlphaNum($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!preg_match('/^[a-zA-Z0-9]+$/', $value)) {
            $this->addError('alpha_num', 'This field must contain only letters and numbers');
            return false;
        }

        return true;
    }

    /**
     * Password strength validation
     */
    public function validatePassword($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        $errors = [];

        if (strlen($value) < 8) {
            $errors[] = 'at least 8 characters';
        }

        if (!preg_match('/[a-z]/', $value)) {
            $errors[] = 'one lowercase letter';
        }

        if (!preg_match('/[A-Z]/', $value)) {
            $errors[] = 'one uppercase letter';
        }

        if (!preg_match('/[0-9]/', $value)) {
            $errors[] = 'one number';
        }

        if (!preg_match('/[^a-zA-Z0-9]/', $value)) {
            $errors[] = 'one special character';
        }

        if (!empty($errors)) {
            $this->addError('password', 'Password must contain ' . implode(', ', $errors));
            return false;
        }

        return true;
    }

    /**
     * Username validation
     */
    public function validateUsername($value): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $value)) {
            $this->addError('username', 'Username can only contain letters, numbers, underscores, and hyphens');
            return false;
        }

        if (strlen($value) < 3 || strlen($value) > 50) {
            $this->addError('username', 'Username must be between 3 and 50 characters');
            return false;
        }

        return true;
    }

    /**
     * In validation
     */
    public function validateIn($value, ...$options): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (!in_array($value, $options)) {
            $this->addError('in', 'This field must be one of: ' . implode(', ', $options));
            return false;
        }

        return true;
    }

    /**
     * Not in validation
     */
    public function validateNotIn($value, ...$options): bool
    {
        if (empty($value)) {
            return true; // Let required rule handle empty values
        }

        if (in_array($value, $options)) {
            $this->addError('not_in', 'This field cannot be one of: ' . implode(', ', $options));
            return false;
        }

        return true;
    }

    /**
     * Add validation error
     */
    private function addError(string $rule, string $message): void
    {
        $this->errors[] = [
            'field' => $this->currentField,
            'rule' => $rule,
            'message' => $message
        ];
    }

    /**
     * Get validation errors
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Get error message for rule
     */
    public function getErrorMessage(string $rule, string $field = ''): string
    {
        $messages = [
            'required' => 'This field is required',
            'email' => 'Please enter a valid email address',
            'min' => 'This field must be at least {min} characters',
            'max' => 'This field must not exceed {max} characters',
            'numeric' => 'This field must be a number',
            'integer' => 'This field must be an integer',
            'url' => 'Please enter a valid URL',
            'ip' => 'Please enter a valid IP address',
            'alpha' => 'This field must contain only letters',
            'alpha_num' => 'This field must contain only letters and numbers',
            'password' => 'Password does not meet requirements',
            'username' => 'Please enter a valid username',
            'in' => 'This field must be one of the allowed values',
            'not_in' => 'This field cannot be one of the restricted values'
        ];

        return $messages[$rule] ?? 'Validation failed';
    }

    /**
     * Set custom error messages
     */
    public function setCustomMessages(array $messages): void
    {
        $this->customMessages = $messages;
    }

    /**
     * Sanitize input value
     */
    public function sanitize($value, string $type = 'string')
    {
        switch ($type) {
            case 'email':
                return filter_var($value, FILTER_SANITIZE_EMAIL);
            case 'url':
                return filter_var($value, FILTER_SANITIZE_URL);
            case 'int':
                return filter_var($value, FILTER_SANITIZE_NUMBER_INT);
            case 'float':
                return filter_var($value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            case 'string':
            default:
                return filter_var($value, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }
    }

    /**
     * Validate array of data
     */
    public function validateArray(array $data, array $rules): array
    {
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $this->currentField = $field;
            $value = $data[$field] ?? null;

            if (!$this->validate($value, $ruleString)) {
                $errors[$field] = array_map(function ($error) {
                    return $error['message'];
                }, array_filter($this->errors, function ($error) use ($field) {
                    return $error['field'] === $field;
                }));
            }
        }

        return $errors;
    }

    /**
     * Check if validation passed
     */
    public function passes(): bool
    {
        return empty($this->errors);
    }

    /**
     * Check if validation failed
     */
    public function fails(): bool
    {
        return !empty($this->errors);
    }
}