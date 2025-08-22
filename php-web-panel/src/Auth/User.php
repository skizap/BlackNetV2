<?php
/**
 * BlackNet v2 - User Entity
 *
 * Represents a user in the system with security features
 */

namespace BlackNet\Auth;

use DateTime;
use DateTimeZone;

class User
{
    /** @var string */
    public string $id;

    /** @var string */
    public string $username;

    /** @var string */
    public string $email;

    /** @var string */
    public string $password_hash;

    /** @var string */
    public string $salt;

    /** @var string */
    public string $role;

    /** @var bool */
    public bool $is_active;

    /** @var bool */
    public bool $is_verified;

    /** @var string|null */
    public ?string $mfa_secret;

    /** @var bool */
    public bool $mfa_enabled;

    /** @var DateTime|null */
    public ?DateTime $last_login_at;

    /** @var int */
    public int $failed_login_attempts;

    /** @var DateTime|null */
    public ?DateTime $locked_until;

    /** @var DateTime */
    public DateTime $password_changed_at;

    /** @var DateTime */
    public DateTime $created_at;

    /** @var DateTime */
    public DateTime $updated_at;

    /** @var DateTime|null */
    public ?DateTime $deleted_at;

    /**
     * Create User from database row
     */
    public static function fromArray(array $data): self
    {
        $user = new self();

        $user->id = $data['id'];
        $user->username = $data['username'];
        $user->email = $data['email'];
        $user->password_hash = $data['password_hash'];
        $user->salt = $data['salt'];
        $user->role = $data['role'];
        $user->is_active = (bool) $data['is_active'];
        $user->is_verified = (bool) $data['is_verified'];
        $user->mfa_secret = $data['mfa_secret'] ?? null;
        $user->mfa_enabled = (bool) $data['mfa_enabled'];
        $user->last_login_at = $data['last_login_at'] ? new DateTime($data['last_login_at']) : null;
        $user->failed_login_attempts = (int) $data['failed_login_attempts'];
        $user->locked_until = $data['locked_until'] ? new DateTime($data['locked_until']) : null;
        $user->password_changed_at = new DateTime($data['password_changed_at']);
        $user->created_at = new DateTime($data['created_at']);
        $user->updated_at = new DateTime($data['updated_at']);
        $user->deleted_at = $data['deleted_at'] ? new DateTime($data['deleted_at']) : null;

        return $user;
    }

    /**
     * Convert User to array for database storage
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->email,
            'password_hash' => $this->password_hash,
            'salt' => $this->salt,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'is_verified' => $this->is_verified,
            'mfa_secret' => $this->mfa_secret,
            'mfa_enabled' => $this->mfa_enabled,
            'last_login_at' => $this->last_login_at?->format('Y-m-d H:i:s'),
            'failed_login_attempts' => $this->failed_login_attempts,
            'locked_until' => $this->locked_until?->format('Y-m-d H:i:s'),
            'password_changed_at' => $this->password_changed_at->format('Y-m-d H:i:s'),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            'deleted_at' => $this->deleted_at?->format('Y-m-d H:i:s')
        ];
    }

    /**
     * Check if user has specific role
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Check if user is admin
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Check if user is analyst
     */
    public function isAnalyst(): bool
    {
        return $this->hasRole('analyst') || $this->isAdmin();
    }

    /**
     * Check if user is active
     */
    public function isActive(): bool
    {
        return $this->is_active && $this->deleted_at === null;
    }

    /**
     * Check if user is locked out
     */
    public function isLocked(): bool
    {
        return $this->locked_until !== null &&
               $this->locked_until > new DateTime('now', new DateTimeZone('UTC'));
    }

    /**
     * Check if user needs email verification
     */
    public function needsVerification(): bool
    {
        return !$this->is_verified;
    }

    /**
     * Check if user has MFA enabled
     */
    public function hasMFA(): bool
    {
        return $this->mfa_enabled && $this->mfa_secret !== null;
    }

    /**
     * Get user's full name (username as fallback)
     */
    public function getDisplayName(): string
    {
        return $this->username;
    }

    /**
     * Get user's avatar URL
     */
    public function getAvatarUrl(): string
    {
        // Generate avatar based on email hash (Gravatar style)
        $hash = md5(strtolower(trim($this->email)));
        return "https://www.gravatar.com/avatar/{$hash}?d=identicon&s=150";
    }

    /**
     * Get time since last login
     */
    public function getLastLoginRelative(): string
    {
        if (!$this->last_login_at) {
            return 'Never';
        }

        $now = new DateTime('now', new DateTimeZone('UTC'));
        $diff = $now->diff($this->last_login_at);

        if ($diff->days > 0) {
            return $diff->days . ' day' . ($diff->days > 1 ? 's' : '') . ' ago';
        } elseif ($diff->h > 0) {
            return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
        } elseif ($diff->i > 0) {
            return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
        } else {
            return 'Just now';
        }
    }

    /**
     * Check if password needs to be changed
     */
    public function passwordNeedsChange(): bool
    {
        $passwordAge = new DateTime('now', new DateTimeZone('UTC'));
        $diff = $passwordAge->diff($this->password_changed_at);

        // Password expires after 90 days
        return $diff->days >= 90;
    }

    /**
     * Get user's permissions
     */
    public function getPermissions(): array
    {
        $permissions = [
            'view_dashboard' => true,
            'view_clients' => true,
            'view_commands' => true,
            'execute_commands' => false,
            'manage_users' => false,
            'view_audit_logs' => false,
            'manage_settings' => false,
            'view_education' => true
        ];

        switch ($this->role) {
            case 'admin':
                $permissions = array_merge($permissions, [
                    'execute_commands' => true,
                    'manage_users' => true,
                    'view_audit_logs' => true,
                    'manage_settings' => true
                ]);
                break;
            case 'analyst':
                $permissions = array_merge($permissions, [
                    'execute_commands' => true,
                    'view_audit_logs' => true
                ]);
                break;
        }

        return $permissions;
    }

    /**
     * Check if user has specific permission
     */
    public function hasPermission(string $permission): bool
    {
        $permissions = $this->getPermissions();
        return $permissions[$permission] ?? false;
    }
}