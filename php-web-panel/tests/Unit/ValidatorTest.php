<?php
/**
 * BlackNet v2 - Validator Unit Tests
 */

namespace BlackNet\Tests\Unit;

use PHPUnit\Framework\TestCase;
use BlackNet\Validation\Validator;

class ValidatorTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    protected function tearDown(): void
    {
        // Reset validator state
        $this->validator = new Validator();
    }

    public function testRequiredValidation(): void
    {
        // Test valid required field
        $this->assertTrue($this->validator->validate('test', 'required'));

        // Test empty string
        $this->assertFalse($this->validator->validate('', 'required'));

        // Test null value
        $this->assertFalse($this->validator->validate(null, 'required'));

        // Test empty array
        $this->assertFalse($this->validator->validate([], 'required'));
    }

    public function testEmailValidation(): void
    {
        // Test valid emails
        $validEmails = [
            'test@example.com',
            'user.name@domain.co.uk',
            'user+tag@example.org'
        ];

        foreach ($validEmails as $email) {
            $this->assertTrue($this->validator->validate($email, 'email'), "Email {$email} should be valid");
        }

        // Test invalid emails
        $invalidEmails = [
            'invalid-email',
            '@example.com',
            'user@',
            'user..name@example.com',
            'user@.example.com'
        ];

        foreach ($invalidEmails as $email) {
            $this->assertFalse($this->validator->validate($email, 'email'), "Email {$email} should be invalid");
        }
    }

    public function testMinLengthValidation(): void
    {
        // Test valid minimum length
        $this->assertTrue($this->validator->validate('hello', 'min:3'));

        // Test invalid minimum length
        $this->assertFalse($this->validator->validate('hi', 'min:3'));

        // Test empty value (should pass)
        $this->assertTrue($this->validator->validate('', 'min:3'));
    }

    public function testMaxLengthValidation(): void
    {
        // Test valid maximum length
        $this->assertTrue($this->validator->validate('hello', 'max:10'));

        // Test invalid maximum length
        $this->assertFalse($this->validator->validate('this is a very long string', 'max:10'));

        // Test empty value (should pass)
        $this->assertTrue($this->validator->validate('', 'max:10'));
    }

    public function testNumericValidation(): void
    {
        // Test valid numeric values
        $validNumbers = ['123', '123.45', '-123', '+123'];

        foreach ($validNumbers as $number) {
            $this->assertTrue($this->validator->validate($number, 'numeric'), "Value {$number} should be numeric");
        }

        // Test invalid numeric values
        $invalidNumbers = ['abc', '12a', '12.34.56', ''];

        foreach ($invalidNumbers as $number) {
            $this->assertFalse($this->validator->validate($number, 'numeric'), "Value {$number} should not be numeric");
        }
    }

    public function testIntegerValidation(): void
    {
        // Test valid integers
        $validIntegers = ['123', '-123', '+123', '0'];

        foreach ($validIntegers as $integer) {
            $this->assertTrue($this->validator->validate($integer, 'integer'), "Value {$integer} should be integer");
        }

        // Test invalid integers
        $invalidIntegers = ['123.45', 'abc', '12a', '12.0'];

        foreach ($invalidIntegers as $integer) {
            $this->assertFalse($this->validator->validate($integer, 'integer'), "Value {$integer} should not be integer");
        }
    }

    public function testUrlValidation(): void
    {
        // Test valid URLs
        $validUrls = [
            'https://example.com',
            'http://example.com',
            'https://www.example.com/path?query=value',
            'ftp://example.com/file.txt'
        ];

        foreach ($validUrls as $url) {
            $this->assertTrue($this->validator->validate($url, 'url'), "URL {$url} should be valid");
        }

        // Test invalid URLs
        $invalidUrls = [
            'not-a-url',
            'example.com',
            'http://',
            'https://'
        ];

        foreach ($invalidUrls as $url) {
            $this->assertFalse($this->validator->validate($url, 'url'), "URL {$url} should be invalid");
        }
    }

    public function testAlphaValidation(): void
    {
        // Test valid alpha strings
        $this->assertTrue($this->validator->validate('HelloWorld', 'alpha'));
        $this->assertTrue($this->validator->validate('ABC', 'alpha'));

        // Test invalid alpha strings
        $this->assertFalse($this->validator->validate('Hello123', 'alpha'));
        $this->assertFalse($this->validator->validate('Hello World', 'alpha'));
        $this->assertFalse($this->validator->validate('Hello-World', 'alpha'));
    }

    public function testAlphaNumValidation(): void
    {
        // Test valid alphanumeric strings
        $this->assertTrue($this->validator->validate('Hello123', 'alpha_num'));
        $this->assertTrue($this->validator->validate('ABC123', 'alpha_num'));

        // Test invalid alphanumeric strings
        $this->assertFalse($this->validator->validate('Hello World', 'alpha_num'));
        $this->assertFalse($this->validator->validate('Hello-World', 'alpha_num'));
        $this->assertFalse($this->validator->validate('Hello@123', 'alpha_num'));
    }

    public function testUsernameValidation(): void
    {
        // Test valid usernames
        $validUsernames = ['testuser', 'user123', 'user_name', 'user-name'];

        foreach ($validUsernames as $username) {
            $this->assertTrue($this->validator->validate($username, 'username'), "Username {$username} should be valid");
        }

        // Test invalid usernames
        $invalidUsernames = ['us', 'user@domain.com', 'user name', 'user.name'];

        foreach ($invalidUsernames as $username) {
            $this->assertFalse($this->validator->validate($username, 'username'), "Username {$username} should be invalid");
        }
    }

    public function testInValidation(): void
    {
        // Test valid values
        $this->assertTrue($this->validator->validate('admin', 'in:admin,user,guest'));
        $this->assertTrue($this->validator->validate('user', 'in:admin,user,guest'));

        // Test invalid values
        $this->assertFalse($this->validator->validate('superuser', 'in:admin,user,guest'));
        $this->assertFalse($this->validator->validate('admin123', 'in:admin,user,guest'));
    }

    public function testNotInValidation(): void
    {
        // Test valid values
        $this->assertTrue($this->validator->validate('superuser', 'not_in:admin,user,guest'));
        $this->assertTrue($this->validator->validate('admin123', 'not_in:admin,user,guest'));

        // Test invalid values
        $this->assertFalse($this->validator->validate('admin', 'not_in:admin,user,guest'));
        $this->assertFalse($this->validator->validate('user', 'not_in:admin,user,guest'));
    }

    public function testPasswordValidation(): void
    {
        // Test valid passwords
        $validPasswords = [
            'Password123!',
            'SecurePass1@',
            'MyPassword123#'
        ];

        foreach ($validPasswords as $password) {
            $this->assertTrue($this->validator->validate($password, 'password'), "Password should be valid");
        }

        // Test invalid passwords
        $invalidPasswords = [
            'password',      // No uppercase, number, special char
            'PASSWORD123',   // No lowercase, special char
            'Password!',     // No number
            'Pass1',         // Too short
            'Password123'    // No special character
        ];

        foreach ($invalidPasswords as $password) {
            $this->assertFalse($this->validator->validate($password, 'password'), "Password should be invalid");
        }
    }

    public function testMultipleRules(): void
    {
        // Test multiple rules with pipe separator
        $this->assertTrue($this->validator->validate('test@example.com', 'required|email'));
        $this->assertFalse($this->validator->validate('invalid-email', 'required|email'));
        $this->assertFalse($this->validator->validate('', 'required|email'));
    }

    public function testValidationErrors(): void
    {
        // Test error collection
        $this->validator->validate('', 'required');
        $this->validator->validate('invalid-email', 'email');
        $this->validator->validate('short', 'min:10');

        $errors = $this->validator->getErrors();

        $this->assertCount(3, $errors);
        $this->assertArrayHasKey('required', $errors[0]);
        $this->assertArrayHasKey('email', $errors[1]);
        $this->assertArrayHasKey('min', $errors[2]);
    }

    public function testValidationPasses(): void
    {
        $this->validator->validate('test@example.com', 'required|email');
        $this->assertTrue($this->validator->passes());
        $this->assertFalse($this->validator->fails());
    }

    public function testValidationFails(): void
    {
        $this->validator->validate('', 'required');
        $this->assertFalse($this->validator->passes());
        $this->assertTrue($this->validator->fails());
    }

    public function testSanitization(): void
    {
        // Test email sanitization
        $result = $this->validator->sanitize('test@example.com', 'email');
        $this->assertEquals('test@example.com', $result);

        // Test string sanitization
        $result = $this->validator->sanitize('<script>alert("xss")</script>Hello', 'string');
        $this->assertEquals('alert("xss")Hello', $result); // HTML tags should be stripped
    }

    public function testArrayValidation(): void
    {
        $data = [
            'username' => 'testuser',
            'email' => 'invalid-email',
            'password' => 'password123'
        ];

        $rules = [
            'username' => 'required|min:3',
            'email' => 'required|email',
            'password' => 'required|min:8'
        ];

        $errors = $this->validator->validateArray($data, $rules);

        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayNotHasKey('username', $errors);
        $this->assertArrayNotHasKey('password', $errors);
    }
}