<?php

declare(strict_types=1);

/**
 * Reusable user edit modal dialog rendered via Gfh\Core\View\View.
 *
 * @var string $userId
 * @var string $userName
 * @var string $username
 * @var string $role
 * @var bool $isSelf
 * @var array<string, string> $roleLabels
 */
?>
<dialog id="edit-<?= $this->e($userId) ?>" class="modal modal-lg" aria-labelledby="edit-<?= $this->e($userId) ?>-title" data-id="<?= $this->e($userId) ?>">
  <div class="modal-head">
    <h2 id="edit-<?= $this->e($userId) ?>-title" class="title-lg">Edit <?= $this->e($userName) ?></h2>
    <button type="button" data-dialog-close class="btn btn-ghost btn-sm !px-2" aria-label="Close dialog"><svg width="20" height="20" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
  </div>
  <form id="edit-<?= $this->e($userId) ?>-form" method="post" action="/users/update">
    <div class="modal-body space-y-4">
      <input type="hidden" name="user_id" value="<?= $this->e($userId) ?>">
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label for="edit-<?= $this->e($userId) ?>-name" class="label">Full name</label><input id="edit-<?= $this->e($userId) ?>-name" name="name" type="text" autocomplete="off" class="input" value="<?= $this->e($userName) ?>" required maxlength="120"></div>
        <div><label for="edit-<?= $this->e($userId) ?>-username" class="label">Username</label><input id="edit-<?= $this->e($userId) ?>-username" name="username" type="text" autocomplete="off" class="input" value="<?= $this->e($username) ?>" required maxlength="60" pattern="[A-Za-z0-9._\-]{3,60}"></div>
        <div>
          <label for="edit-<?= $this->e($userId) ?>-role" class="label">Role</label>
          <select id="edit-<?= $this->e($userId) ?>-role" name="role" class="input"<?= $isSelf ? ' disabled' : '' ?> required>
            <?php foreach ($roleLabels as $rk => $rl): ?>
              <option value="<?= $this->e($rk) ?>"<?= $role === $rk ? ' selected' : '' ?>><?= $this->e($rl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><p class="label">User ID</p><p class="flex min-h-[44px] items-center text-sm text-slate-800"><?= $this->e($userId) ?></p></div>
      </div>
    </div>
    <div class="modal-foot"><button type="button" data-dialog-close class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Save changes</button></div>
  </form>
</dialog>
