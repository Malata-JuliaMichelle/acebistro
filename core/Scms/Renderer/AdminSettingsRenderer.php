<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\Http\Request;
use Gfh\Core\Scms\ScmsService;

/**
 * Renders profile.html, user-accounts.html, and settings.html.
 */
final class AdminSettingsRenderer
{
    public function __construct(
        private readonly ScmsService $service,
        private readonly ShellAndSharedRenderer $shell,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function populateProfile(string $html, array $user): string
    {
        $v = $this->shell->view();
        $userId = $v->e($user['user_id'] ?? 'USR-01');
        $name = $v->e($user['name'] ?? 'Carl John');
        $username = $v->e($user['username'] ?? 'carljohn');
        $roleLabel = $v->e(ScmsService::roleLabel((string) ($user['role'] ?? 'admin')));

        $html = str_replace('<input type="hidden" name="user_id" value="">', '<input type="hidden" name="user_id" value="' . $userId . '">', $html);
        $html = (string) preg_replace('#(<input id="name"[^>]*\bvalue=")[^"]*(")#', '${1}' . $name . '${2}', $html, 1);
        $html = (string) preg_replace('#(<input id="username"[^>]*\bvalue=")[^"]*(")#', '${1}' . $username . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label">Username</p><p[^>]*>)[^<]*(</p>)#', '${1}' . $username . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label">Role</p><p[^>]*>)[^<]*(</p>)#', '${1}' . $roleLabel . '${2}', $html, 1);

        return $html;
    }

    /** @param array<string, mixed> $actor */
    public function populateUserAccounts(string $html, array $actor, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $q = trim((string) ($request->query()['q'] ?? ''));
        $roleFilter = trim((string) ($request->query()['role'] ?? 'all'));
        if ($roleFilter === '') {
            $roleFilter = 'all';
        }

        $allUsers = $pdo->query('SELECT * FROM user_account ORDER BY user_id ASC')->fetchAll();
        $counts = ['all' => count($allUsers), 'admin' => 0, 'cashier' => 0, 'kitchen' => 0, 'inventory' => 0, 'procurement' => 0];
        foreach ($allUsers as $u) {
            $r = (string) $u['role'];
            if (isset($counts[$r])) {
                $counts[$r]++;
            }
        }

        $labels = ['all' => 'All', 'admin' => 'Admin', 'cashier' => 'Cashier', 'kitchen' => 'Kitchen', 'inventory' => 'Inventory', 'procurement' => 'Procurement'];
        foreach ($labels as $rKey => $rText) {
            $pressed = $roleFilter === $rKey ? 'true' : 'false';
            $cnt = $counts[$rKey] ?? 0;
            $html = (string) preg_replace(
                '#<button type="submit" form="filter-users" name="role" value="' . $rKey . '" aria-pressed="[^"]*">[^<]*</button>#',
                '<button type="submit" form="filter-users" name="role" value="' . $rKey . '" aria-pressed="' . $pressed . '">' . $rText . ' (' . $cnt . ')</button>',
                $html,
                1,
            );
        }

        if ($q !== '') {
            $html = (string) preg_replace(
                '#(<input id="user-search"[^>]*)\bplaceholder=#',
                '$1 value="' . $v->e($q) . '" placeholder=',
                $html,
                1,
            );
        }

        $filtered = array_values(array_filter($allUsers, static function (array $u) use ($q, $roleFilter): bool {
            if ($roleFilter !== 'all' && $u['role'] !== $roleFilter) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($u['name'] . ' ' . $u['username']);
                if (!str_contains($hay, mb_strtolower($q))) {
                    return false;
                }
            }
            return true;
        }));

        $rowsHtml = [];
        $dialogsHtml = [];
        foreach ($filtered as $u) {
            $uId = (string) $u['user_id'];
            $uName = (string) $u['name'];
            $uUser = (string) $u['username'];
            $uRole = (string) $u['role'];
            $uRoleLabel = ScmsService::roleLabel($uRole);
            $uShortRole = ucfirst($uRole);
            $uInit = ScmsService::initials($uName);
            $isSelf = $uId === (string) ($actor['user_id'] ?? 'USR-01');
            $isActive = (bool) $u['is_active'];
            $youTag = $isSelf ? ' <span class="font-normal text-slate-600">(you)</span>' : '';

            $badge = $isActive
                ? '<span class="badge badge-brand"><svg width="14" height="14" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>Active</span>'
                : '<span class="badge badge-slate"><svg width="14" height="14" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg>Inactive</span>';

            $lastLoginRaw = (string) ($u['last_login_at'] ?? '');
            $lastLoginCell = $lastLoginRaw !== ''
                ? '<time datetime="' . $v->e($lastLoginRaw) . '">' . $v->e(date('M j, g:i A', (int) strtotime($lastLoginRaw))) . '</time>'
                : 'Never';

            $actions = '<button type="button" data-dialog-open="edit-' . $v->e($uId) . '" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Edit ' . $v->e($uName) . '" title="Edit"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.854z"/></svg></button>';
            $actions .= '<button type="button" data-dialog-open="dlg-reset-password" data-fill-id="' . $v->e($uId) . '" data-fill-name="' . $v->e($uName) . '" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Reset password for ' . $v->e($uName) . '" title="Reset password"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg></button>';

            if (!$isSelf) {
                if ($isActive) {
                    $actions .= '<button type="button" data-dialog-open="dlg-deactivate" data-fill-id="' . $v->e($uId) . '" data-fill-name="' . $v->e($uName) . '" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Deactivate ' . $v->e($uName) . '" title="Deactivate"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg></button>';
                } else {
                    $actions .= '<form method="post" action="/users/status"><input type="hidden" name="user_id" value="' . $v->e($uId) . '"><input type="hidden" name="is_active" value="1"><button type="submit" class="btn btn-secondary btn-sm !min-h-[44px]" aria-label="Reactivate ' . $v->e($uName) . '">Reactivate</button></form>';
                }
                $actions .= '<button type="button" data-dialog-open="dlg-delete" data-fill-id="' . $v->e($uId) . '" data-fill-name="' . $v->e($uName) . '" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2 text-red-700" aria-label="Delete ' . $v->e($uName) . '" title="Delete"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg></button>';
            }

            $rowsHtml[] = '<tr data-id="' . $v->e($uId) . '">'
                . '<th scope="row"><span class="flex items-center gap-3">'
                . '<span class="hidden h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-tint sm:flex text-xs font-bold text-brand-dark" aria-hidden="true">' . $v->e($uInit) . '</span>'
                . '<span class="min-w-0"><span class="block font-semibold text-slate-900">' . $v->e($uName) . $youTag . '</span>'
                . '<span class="cell-sub sm:hidden">' . $v->e($uUser) . ' · ' . $v->e($uShortRole) . '</span>'
                . '<span class="mt-1 block sm:hidden">' . $badge . '</span></span></span></th>'
                . '<td class="col-sm">' . $v->e($uUser) . '</td>'
                . '<td class="col-md">' . $v->e($uRoleLabel) . '</td>'
                . '<td class="col-sm">' . $badge . '</td>'
                . '<td class="hidden lg:table-cell">' . $lastLoginCell . '</td>'
                . '<td><div class="flex justify-end gap-2">' . $actions . '</div></td>'
                . '</tr>';

            $dialogsHtml[] = $this->shell->partial('user_edit_dialog', [
                'userId' => $uId,
                'userName' => $uName,
                'username' => $uUser,
                'role' => $uRole,
                'isSelf' => $isSelf,
                'roleLabels' => ScmsService::ROLE_LABELS,
            ]);
        }

        $html = (string) preg_replace(
            '#(<table class="table">\s*<caption class="sr-only">Users of the Ace Bistro SCM System</caption>.*?<tbody>).*?(</tbody>)#s',
            '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}',
            $html,
            1,
        );

        return (string) preg_replace(
            '#<dialog id="edit-USR-01".*?(?=<dialog id="dlg-reset-password")#s',
            implode("\n", $dialogsHtml) . "\n",
            $html,
            1,
        );
    }

    public function populateSettings(string $html): string
    {
        $v = $this->shell->view();
        $s = $this->service->settings();
        $pdo = $this->service->pdo();

        foreach (['business_name', 'contact_number', 'address', 'default_near_expiry_days', 'safety_stock_days', 'critical_threshold_pct', 'well_stocked_multiple'] as $key) {
            $html = (string) preg_replace('#(<input id="' . $key . '"[^>]*\bvalue=")[^"]*(")#', '${1}' . $v->e($s[$key]) . '${2}', $html, 1);
        }

        $ingCats = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM ingredient i WHERE i.category = c.name AND i.is_active = true) AS cnt FROM category c WHERE c.kind = 'ingredient' AND c.is_archived = false ORDER BY c.category_id ASC")->fetchAll();
        $ingCatRows = [];
        foreach ($ingCats as $c) {
            $cid = $v->e($c['category_id']);
            $cname = $v->e($c['name']);
            $cnt = (int) $c['cnt'];
            $ingCatRows[] = '<tr data-id="' . $cid . '"><th scope="row" class="font-medium"><span>' . $cname . '</span></th><td class="num"><span>' . $cnt . '</span> ingredients</td><td><div class="flex justify-end gap-2"><button type="button" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Rename ' . $cname . '" data-dialog-open="dlg-rename-category" data-fill-id="' . $cid . '" data-fill-name="' . $cname . '">Edit</button><button type="button" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Archive ' . $cname . '" data-dialog-open="dlg-archive-category" data-fill-id="' . $cid . '" data-fill-name="' . $cname . '">Archive</button></div></td></tr>';
        }
        $html = (string) preg_replace('#(<section class="card min-w-0" aria-labelledby="catI-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $ingCatRows) . "\n" . '${2}', $html, 1);

        $menuCats = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM menu_item m WHERE m.category = c.name AND m.is_active = true) AS cnt FROM category c WHERE c.kind = 'menu' AND c.is_archived = false ORDER BY c.category_id ASC")->fetchAll();
        $menuCatRows = [];
        foreach ($menuCats as $c) {
            $cid = $v->e($c['category_id']);
            $cname = $v->e($c['name']);
            $cnt = (int) $c['cnt'];
            $menuCatRows[] = '<tr data-id="' . $cid . '"><th scope="row" class="font-medium"><span>' . $cname . '</span></th><td class="num"><span>' . $cnt . '</span> dishes</td><td><div class="flex justify-end gap-2"><button type="button" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Rename ' . $cname . '" data-dialog-open="dlg-rename-category" data-fill-id="' . $cid . '" data-fill-name="' . $cname . '">Edit</button><button type="button" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Archive ' . $cname . '" data-dialog-open="dlg-archive-category" data-fill-id="' . $cid . '" data-fill-name="' . $cname . '">Archive</button></div></td></tr>';
        }
        $html = (string) preg_replace('#(<section class="card min-w-0" aria-labelledby="catM-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $menuCatRows) . "\n" . '${2}', $html, 1);

        $units = $pdo->query('SELECT u.*, (SELECT COUNT(*) FROM ingredient i WHERE i.unit = u.name AND i.is_active = true) AS cnt FROM unit u ORDER BY u.unit_id ASC')->fetchAll();
        $unitRows = [];
        foreach ($units as $u) {
            $uid = $v->e($u['unit_id']);
            $uname = $v->e($u['name']);
            $udesc = $v->e($u['description']);
            $cnt = (int) $u['cnt'];
            $unitRows[] = '<tr data-id="' . $uid . '"><th scope="row" class="font-medium"><span>' . $uname . '</span></th><td class="col-sm"><span>' . $udesc . '</span></td><td class="num"><span>' . $cnt . '</span></td><td><div class="flex justify-end"><button type="button" class="btn btn-secondary btn-sm !min-h-[44px] !min-w-[44px] !px-2" aria-label="Edit unit ' . $uname . '" data-dialog-open="dlg-edit-unit" data-fill-id="' . $uid . '" data-fill-name="' . $uname . '" data-fill-note="' . $udesc . '">Edit</button></div></td></tr>';
        }

        return (string) preg_replace('#(<section class="card mt-4 min-w-0 md:mt-6" aria-labelledby="unit-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $unitRows) . "\n" . '${2}', $html, 1);
    }
}
