<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Service;

use Gfh\Core\Scms\ScmsService;

/**
 * Authentication, self-service profile, and staff user account management for Ace Bistro SCMS.
 */
final class AuthAndUserService
{
    public function __construct(private readonly ScmsRepositorySupport $support)
    {
    }

    /** @return array<string, mixed>|null */
    public function findUserById(string $userId): ?array
    {
        $stmt = $this->support->pdo()->prepare('SELECT * FROM user_account WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array{ok: bool, alert?: string, user?: array<string, mixed>, redirect?: string} */
    public function authenticate(string $username, string $password): array
    {
        $username = trim($username);
        if ($username === '' || $password === '') {
            return ['ok' => false, 'alert' => 'empty'];
        }

        $stmt = $this->support->pdo()->prepare('SELECT * FROM user_account WHERE LOWER(username) = LOWER(:u)');
        $stmt->execute(['u' => $username]);
        $user = $stmt->fetch();

        if (!is_array($user)) {
            return ['ok' => false, 'alert' => 'invalid'];
        }

        $maxAttempts = max(1, $this->support->db()->config()->int('LOGIN_MAX_ATTEMPTS', 5));
        $lockoutMinutes = max(1, $this->support->db()->config()->int('LOGIN_LOCKOUT_MINUTES', 15));

        $isLockedUntil = false;
        if (!empty($user['locked_until'])) {
            $lockTs = strtotime((string) $user['locked_until']);
            if ($lockTs !== false && $lockTs > time()) {
                $isLockedUntil = true;
            }
        }

        if (!(bool) $user['is_active'] || (int) $user['failed_attempts'] >= $maxAttempts || $isLockedUntil) {
            return ['ok' => false, 'alert' => 'locked'];
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) $user['failed_attempts'] + 1;
            $lockedUntil = $attempts >= $maxAttempts
                ? (new \DateTimeImmutable("+{$lockoutMinutes} minutes"))->format(\DateTimeInterface::ATOM)
                : null;
            $upd = $this->support->pdo()->prepare('UPDATE user_account SET failed_attempts = :a, locked_until = :lu WHERE user_id = :id');
            $upd->execute(['a' => $attempts, 'lu' => $lockedUntil, 'id' => $user['user_id']]);

            return ['ok' => false, 'alert' => $attempts >= $maxAttempts ? 'locked' : 'invalid'];
        }

        $now = '2026-11-06T11:30:00+08:00';
        $upd = $this->support->pdo()->prepare('UPDATE user_account SET failed_attempts = 0, locked_until = NULL, last_login_at = :now WHERE user_id = :id');
        $upd->execute(['now' => $now, 'id' => $user['user_id']]);
        $user['last_login_at'] = $now;

        return [
            'ok' => true,
            'user' => $user,
            'redirect' => ScmsService::startPage((string) $user['role']),
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function updateAccount(array $actor, array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $errors = [];

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Enter a value for full name (120 characters at most).';
        }

        $username = (string) $actor['username'];
        if (($actor['role'] ?? '') === 'admin' && isset($input['username'])) {
            $candidate = trim((string) $input['username']);
            if (preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $candidate) !== 1) {
                $errors['username'] = 'Use 3 to 60 letters, numbers, dots, dashes or underscores.';
            } else {
                $chk = $this->support->pdo()->prepare('SELECT user_id FROM user_account WHERE LOWER(username) = LOWER(:u) AND user_id <> :id');
                $chk->execute(['u' => $candidate, 'id' => $actor['user_id']]);
                if ($chk->fetch() !== false) {
                    $errors['username'] = 'That username is already taken.';
                } else {
                    $username = $candidate;
                }
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Check the highlighted fields and try again.', 'errors' => $errors];
        }

        $stmt = $this->support->pdo()->prepare('UPDATE user_account SET name = :n, username = :u WHERE user_id = :id');
        $stmt->execute([
            'n' => $name,
            'u' => $username,
            'id' => $actor['user_id'],
        ]);

        return ['ok' => true, 'message' => 'Your account details were updated.'];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function changePassword(array $actor, array $input): array
    {
        $current = (string) ($input['current_password'] ?? '');
        $newPw = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');
        $errors = [];

        if ($current === '' || !password_verify($current, (string) $actor['password_hash'])) {
            $errors['current_password-wrong'] = 'That is not your current password. Check it and try again.';
        }
        if (preg_match('/^(?=.*[A-Za-z])(?=.*[0-9]).{8,72}$/', $newPw) !== 1) {
            $errors['new_password'] = 'Use 8 to 72 characters with at least one letter and one number.';
        }
        if ($newPw !== $confirm) {
            $errors['confirm_password-mismatch'] = 'The two new passwords do not match.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Could not change password. Please check the fields below.', 'errors' => $errors];
        }

        $hash = password_hash($newPw, PASSWORD_BCRYPT, ['cost' => 10]);
        $stmt = $this->support->pdo()->prepare('UPDATE user_account SET password_hash = :h WHERE user_id = :id');
        $stmt->execute(['h' => $hash, 'id' => $actor['user_id']]);

        return ['ok' => true, 'message' => 'Your password was changed.'];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function createUser(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $role = trim((string) ($input['role'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $errors = [];

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['add-user-name'] = 'Enter the full name (120 characters at most).';
        }
        if (preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $username) !== 1) {
            $errors['add-user-username'] = 'Use 3 to 60 letters, numbers, dots, dashes or underscores.';
        } else {
            $chk = $this->support->pdo()->prepare('SELECT user_id FROM user_account WHERE LOWER(username) = LOWER(:u)');
            $chk->execute(['u' => $username]);
            if ($chk->fetch() !== false) {
                $errors['add-user-username'] = 'That username is already in use.';
            }
        }
        if (!isset(ScmsService::ROLE_LABELS[$role])) {
            $errors['add-user-role'] = 'Choose a role.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors['add-user-password'] = 'Password must be 8 to 72 characters.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Please fix the highlighted user fields.', 'errors' => $errors];
        }

        $newId = $this->support->nextSequenceId('scms_user_id_seq', 'USR-', 2);
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
        $stmt = $this->support->pdo()->prepare(
            'INSERT INTO user_account (user_id, name, username, password_hash, role, is_active, last_login_at) VALUES (:id, :n, :u, :h, :r, true, NULL)',
        );
        $stmt->execute(['id' => $newId, 'n' => $name, 'u' => $username, 'h' => $hash, 'r' => $role]);

        return ['ok' => true, 'message' => "User account for {$name} ({$username}) was created."];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string, errors?: array<string, string>}
     */
    public function updateUser(array $actor, array $input): array
    {
        $userId = trim((string) ($input['user_id'] ?? ''));
        $target = $this->findUserById($userId);
        if ($target === null) {
            return ['ok' => false, 'message' => 'User account not found.'];
        }

        $name = trim((string) ($input['name'] ?? ''));
        $username = trim((string) ($input['username'] ?? ''));
        $role = trim((string) ($input['role'] ?? (string) $target['role']));
        $errors = [];

        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Enter the full name (120 characters at most).';
        }
        if (preg_match('/^[A-Za-z0-9._\-]{3,60}$/', $username) !== 1) {
            $errors['username'] = 'Use 3 to 60 letters, numbers, dots, dashes or underscores.';
        } else {
            $chk = $this->support->pdo()->prepare('SELECT user_id FROM user_account WHERE LOWER(username) = LOWER(:u) AND user_id <> :id');
            $chk->execute(['u' => $username, 'id' => $userId]);
            if ($chk->fetch() !== false) {
                $errors['username'] = 'That username is already in use.';
            }
        }
        if ($userId === (string) $actor['user_id']) {
            $role = (string) $target['role'];
        } elseif (!isset(ScmsService::ROLE_LABELS[$role])) {
            $errors['role'] = 'Choose a valid role.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'message' => 'Check the user details and try again.', 'errors' => $errors];
        }

        $stmt = $this->support->pdo()->prepare('UPDATE user_account SET name = :n, username = :u, role = :r WHERE user_id = :id');
        $stmt->execute(['n' => $name, 'u' => $username, 'r' => $role, 'id' => $userId]);

        return ['ok' => true, 'message' => "Updated {$name}."];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function setUserStatus(array $actor, array $input): array
    {
        $userId = trim((string) ($input['user_id'] ?? ''));
        $target = $this->findUserById($userId);
        if ($target === null) {
            return ['ok' => false, 'message' => 'User account not found.'];
        }
        if ($userId === (string) $actor['user_id']) {
            return ['ok' => false, 'message' => 'You cannot deactivate your own signed-in account.'];
        }

        $active = ((string) ($input['is_active'] ?? '0')) === '1';
        $stmt = $this->support->pdo()->prepare('UPDATE user_account SET is_active = :a, failed_attempts = 0, locked_until = NULL WHERE user_id = :id');
        $stmt->execute(['a' => ScmsRepositorySupport::pgBool($active), 'id' => $userId]);

        $verb = $active ? 'reactivated' : 'deactivated';

        return ['ok' => true, 'message' => "{$target['name']} was {$verb}."];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function resetUserPassword(array $input): array
    {
        $userId = trim((string) ($input['user_id'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $target = $this->findUserById($userId);
        if ($target === null) {
            return ['ok' => false, 'message' => 'User account not found.'];
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            return ['ok' => false, 'message' => 'New password must be 8 to 72 characters.'];
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
        $stmt = $this->support->pdo()->prepare('UPDATE user_account SET password_hash = :h, failed_attempts = 0, locked_until = NULL WHERE user_id = :id');
        $stmt->execute(['h' => $hash, 'id' => $userId]);

        return ['ok' => true, 'message' => "Password reset for {$target['name']}."];
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{ok: bool, message: string}
     */
    public function deleteUser(array $actor, array $input): array
    {
        $userId = trim((string) ($input['user_id'] ?? ''));
        $target = $this->findUserById($userId);
        if ($target === null) {
            return ['ok' => false, 'message' => 'User account not found.'];
        }
        if ($userId === (string) $actor['user_id']) {
            return ['ok' => false, 'message' => 'You cannot delete your own account.'];
        }

        $hasOrders = $this->support->countWhere('customer_order', 'user_id = :id', ['id' => $userId]) > 0;
        $hasTxns = $this->support->countWhere('inventory_transaction', 'user_id = :id', ['id' => $userId]) > 0;
        $hasPos = $this->support->countWhere('purchase_order', 'created_by = :id', ['id' => $userId]) > 0;

        if ($hasOrders || $hasTxns || $hasPos) {
            $stmt = $this->support->pdo()->prepare('UPDATE user_account SET is_active = false WHERE user_id = :id');
            $stmt->execute(['id' => $userId]);

            return ['ok' => true, 'message' => "{$target['name']} has recorded history and cannot be deleted; the account was deactivated instead."];
        }

        $stmt = $this->support->pdo()->prepare('DELETE FROM user_account WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);

        return ['ok' => true, 'message' => "{$target['name']} was permanently deleted."];
    }
}
