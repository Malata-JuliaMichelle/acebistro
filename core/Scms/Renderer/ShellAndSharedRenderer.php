<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\App;
use Gfh\Core\Scms\ScmsService;
use Gfh\Core\View\View;

/**
 * Shared HTML shell, login page, View partial renderer, select-option population, and CSRF form injection.
 */
final class ShellAndSharedRenderer
{
    private readonly View $view;

    public function __construct(
        private readonly App $app,
        private readonly ScmsService $service,
    ) {
        $this->view = new View($app->path('templates/scms'));
    }

    public function view(): View
    {
        return $this->view;
    }

    /** @param array<string, mixed> $data */
    public function partial(string $name, array $data = []): string
    {
        return $this->view->render('partials/' . $name, $data);
    }

    public function statusBadge(string $kind, string $status): string
    {
        return $this->partial('status_badge', ['kind' => $kind, 'status' => $status]);
    }

    public function renderLogin(?string $alert = null, string $username = '', string $csrfToken = ''): string
    {
        $html = (string) file_get_contents($this->app->path('login.html'));

        if ($alert !== null && in_array($alert, ['empty', 'invalid', 'locked', 'expired'], true)) {
            $html = (string) preg_replace(
                '#(<div\s+data-login-alert="' . preg_quote($alert, '#') . '")\s+hidden\b#',
                '$1',
                $html,
                1,
            );
        }

        if ($username !== '') {
            $html = (string) preg_replace(
                '#(<input\s+id="login-username"[^>]*\bvalue=")[^"]*(")#',
                '${1}' . $this->view->e($username) . '${2}',
                $html,
                1,
            );
        }

        return $this->injectCsrfTokens($html, $csrfToken);
    }

    /**
     * @param array<string, mixed> $user
     * @param array{type?: string, text?: string}|null $flash
     */
    public function applyShell(string $html, string $page, array $user, string $csrfToken, ?array $flash): string
    {
        $role = (string) ($user['role'] ?? 'admin');
        $settings = $this->service->settings();
        $businessName = $settings['business_name'] ?? 'Ace Bistro';

        $html = (string) preg_replace(
            '#(<html\b[^>]*\bdata-role=")[^"]*(")#i',
            '${1}' . $this->view->e($role) . '${2}',
            $html,
            1,
        );
        if (!str_contains($html, 'data-role="')) {
            $html = (string) preg_replace(
                '#<html\b([^>]*)>#i',
                '<html$1 data-role="' . $this->view->e($role) . '">',
                $html,
                1,
            );
        }

        $sharedData = [
            'startPage' => ScmsService::startPage($role),
            'currentPage' => $page,
            'businessName' => $businessName,
            'userName' => (string) ($user['name'] ?? 'Carl John'),
            'userInitials' => ScmsService::initials((string) ($user['name'] ?? 'Carl John')),
            'roleLabel' => ScmsService::roleLabel($role),
            'csrfToken' => $csrfToken,
            'alerts' => $this->service->alertCounts(),
            'flash' => $flash,
        ];

        $html = (string) preg_replace(
            '#<!-- BEGIN SHARED: sidebar.*?<!-- END SHARED: sidebar -->#s',
            $this->partial('sidebar', $sharedData),
            $html,
            1,
        );
        $html = (string) preg_replace(
            '#<!-- BEGIN SHARED: topbar.*?<!-- END SHARED: topbar -->#s',
            $this->partial('topbar', $sharedData),
            $html,
            1,
        );
        $html = (string) preg_replace(
            '#<!-- BEGIN SHARED: flash.*?<!-- END SHARED: flash -->#s',
            $this->partial('flash', $sharedData),
            $html,
            1,
        );

        return $html;
    }

    public function populateSharedSelectOptions(string $html): string
    {
        $pdo = $this->service->pdo();

        $ings = $pdo->query('SELECT ingredient_id, name, unit FROM ingredient WHERE is_active = true ORDER BY name ASC')->fetchAll();
        $ingOptsWithUnit = '';
        $ingOptsFilter = '<option value="" selected>All ingredients</option>';
        foreach ($ings as $ing) {
            $id = $this->view->e($ing['ingredient_id']);
            $nm = $this->view->e($ing['name']);
            $un = $this->view->e($ing['unit']);
            $ingOptsWithUnit .= '<option value="' . $id . '">' . $nm . ' (' . $un . ')</option>';
            $ingOptsFilter .= '<option value="' . $id . '">' . $nm . '</option>';
        }
        if ($ings === []) {
            $ingOptsWithUnit = '<option value="">No ingredients available</option>';
        }
        foreach (['in-ingredient', 'out-ingredient', 'waste-ingredient', 'count-ingredient'] as $selId) {
            $html = (string) preg_replace(
                '#(<select id="' . $selId . '"[^>]*>).*?(</select>)#s',
                '${1}' . $ingOptsWithUnit . '${2}',
                $html,
            );
        }
        $html = (string) preg_replace(
            '#(<select id="ingredient_id"[^>]*>).*?(</select>)#s',
            '${1}' . $ingOptsFilter . '${2}',
            $html,
        );

        $sups = $pdo->query('SELECT supplier_id, name FROM supplier WHERE is_active = true ORDER BY name ASC')->fetchAll();
        $supOptsReq = '';
        $supOptsPref = '<option value="" selected>No preferred supplier</option>';
        foreach ($sups as $s) {
            $sid = $this->view->e($s['supplier_id']);
            $snm = $this->view->e($s['name']);
            $supOptsReq .= '<option value="' . $sid . '">' . $snm . '</option>';
            $supOptsPref .= '<option value="' . $sid . '">' . $snm . '</option>';
        }
        if ($sups === []) {
            $supOptsReq = '<option value="">No suppliers available</option>';
        }
        $html = (string) preg_replace('#(<select id="in-supplier"[^>]*>).*?(</select>)#s', '${1}' . $supOptsReq . '${2}', $html);
        $html = (string) preg_replace('#(<select id="preferred_supplier_id"[^>]*>).*?(</select>)#s', '${1}' . $supOptsPref . '${2}', $html);

        $pos = $pdo->query("SELECT po.po_id, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id WHERE po.status IN ('sent', 'partial') ORDER BY po.po_id DESC")->fetchAll();
        $poOpts = '<option value="">No purchase order (walk-in)</option>';
        foreach ($pos as $po) {
            $pid = $this->view->e($po['po_id']);
            $snm = $this->view->e($po['supplier_name']);
            $poOpts .= '<option value="' . $pid . '">' . $pid . ' · ' . $snm . '</option>';
        }
        $html = (string) preg_replace('#(<select id="in-po"[^>]*>).*?(</select>)#s', '${1}' . $poOpts . '${2}', $html);

        $users = $pdo->query('SELECT user_id, name FROM user_account ORDER BY name ASC')->fetchAll();
        $userOpts = '<option value="" selected>Everyone</option>';
        foreach ($users as $u) {
            $userOpts .= '<option value="' . $this->view->e($u['user_id']) . '">' . $this->view->e($u['name']) . '</option>';
        }
        $userOpts .= '<option value="system">System (order stock-out)</option>';
        $html = (string) preg_replace('#(<select id="user_id"[^>]*>).*?(</select>)#s', '${1}' . $userOpts . '${2}', $html);

        return $html;
    }

    public function injectCsrfTokens(string $html, string $csrfToken): string
    {
        if ($csrfToken === '') {
            return $html;
        }
        $escaped = $this->view->e($csrfToken);

        return (string) preg_replace_callback(
            '#<form\b([^>]*)>(.*?)</form>#is',
            static function (array $m) use ($escaped): string {
                if (preg_match('#\bmethod=["\']post["\']#i', $m[1]) !== 1) {
                    return $m[0];
                }
                if (str_contains($m[2], 'name="_csrf"') || str_contains($m[2], "name='_csrf'")) {
                    return $m[0];
                }

                return '<form' . $m[1] . '>' . "\n" . '<input type="hidden" name="_csrf" value="' . $escaped . '">' . $m[2] . '</form>';
            },
            $html,
        );
    }
}
