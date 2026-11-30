<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\App;
use Gfh\Core\Auth\Session;
use Gfh\Core\Http\Request;
use Gfh\Core\Http\Response;
use Gfh\Core\Routing\Router;
use Gfh\Core\Support\Services;

/**
 * HTTP controller for the Ace Bistro Supply Chain Management System (SCMS).
 * Handles all 33 HTML pages and all 28 POST endpoints defined in docs/BACKEND-HANDOFF.md.
 */
final class ScmsController
{
    private readonly ScmsService $service;
    private readonly ScmsPageRenderer $renderer;

    public function __construct(
        private readonly App $app,
        private readonly Services $services,
        ?ScmsDatabase $database = null,
    ) {
        $db = $database ?? new ScmsDatabase($app);
        $this->service = new ScmsService($db, $app->path('public/assets/img/dishes'));
        $this->renderer = new ScmsPageRenderer($app, $this->service);
    }

    public function service(): ScmsService
    {
        return $this->service;
    }

    public function registerRoutes(Router $router, array $sessionAndCsrfMiddleware): void
    {
        $router->get('/index.html', fn (Request $q): Response => Response::redirect($q->basePath() . '/login.html'), $sessionAndCsrfMiddleware);
        $router->get('/login.html', fn (Request $q): Response => $this->loginForm($q), $sessionAndCsrfMiddleware);
        $router->get('/login', fn (Request $q): Response => $this->loginForm($q), $sessionAndCsrfMiddleware);
        $router->post('/login', fn (Request $q): Response => $this->loginSubmit($q), $sessionAndCsrfMiddleware);
        $router->post('/logout', fn (Request $q): Response => $this->logout($q), $sessionAndCsrfMiddleware);

        // Register all signed-in .html pages
        foreach (array_keys(ScmsService::PAGE_ROLES) as $pageFile) {
            $router->get('/' . $pageFile, fn (Request $q): Response => $this->showPage($q, $pageFile), $sessionAndCsrfMiddleware);
        }

        // POST endpoints (Section 3 of docs/BACKEND-HANDOFF.md)
        $router->post('/account', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'cashier', 'kitchen', 'inventory', 'procurement'],
            fn (array $u): array => $this->service->updateAccount($u, $q->body()),
            'profile.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/account/password', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'cashier', 'kitchen', 'inventory', 'procurement'],
            fn (array $u): array => $this->service->changePassword($u, $q->body()),
            'profile.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/users', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->createUser($q->body()),
            'user-accounts.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/users/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (array $u): array => $this->service->updateUser($u, $q->body()),
            'user-accounts.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/users/status', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (array $u): array => $this->service->setUserStatus($u, $q->body()),
            'user-accounts.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/users/reset-password', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->resetUserPassword($q->body()),
            'user-accounts.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/users/delete', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (array $u): array => $this->service->deleteUser($u, $q->body()),
            'user-accounts.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/ingredients', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (array $u): array => $this->service->createIngredient($u, $q->body()),
            'inventory.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/ingredients/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (): array => $this->service->updateIngredient($q->body()),
            'inventory-item.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/ingredients/status', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (): array => $this->service->archiveOrStatusIngredient($q->body()),
            'inventory.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/ingredients/archive', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (): array => $this->service->archiveOrStatusIngredient($q->body()),
            'inventory.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/ingredients/reorder-level', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (): array => $this->service->updateReorderLevel($q->body()),
            'inventory-item.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/stock/in', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (array $u): array => $this->service->stockIn($u, $q->body()),
            $this->refererPage($q, 'inventory.html'),
        ), $sessionAndCsrfMiddleware);

        $router->post('/stock/out', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (array $u): array => $this->service->stockDeduction($u, $q->body(), false),
            $this->refererPage($q, 'inventory.html'),
        ), $sessionAndCsrfMiddleware);

        $router->post('/stock/wastage', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory', 'kitchen'],
            fn (array $u): array => $this->service->stockDeduction($u, $q->body(), true),
            $this->refererPage($q, 'inventory.html'),
        ), $sessionAndCsrfMiddleware);

        $router->post('/stock/count', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory'],
            fn (array $u): array => $this->service->stockCount($u, $q->body()),
            $this->refererPage($q, 'inventory.html'),
        ), $sessionAndCsrfMiddleware);

        $router->post('/menu', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->saveMenuItem($q->body(), $q->files(), false),
            'menu.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/menu/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->saveMenuItem($q->body(), $q->files(), true),
            'menu.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/menu/delete', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->deleteMenuItem($q->body()),
            'menu.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/suppliers', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'procurement'],
            fn (): array => $this->service->saveSupplier($q->body(), false),
            'suppliers.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/suppliers/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'procurement'],
            fn (): array => $this->service->saveSupplier($q->body(), true),
            $this->refererPage($q, 'suppliers.html'),
        ), $sessionAndCsrfMiddleware);

        $router->post('/suppliers/delete', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'procurement'],
            fn (): array => $this->service->deleteSupplier($q->body()),
            'suppliers.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/purchase-orders', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'procurement'],
            fn (array $u): array => $this->service->createPurchaseOrder($u, $q->body()),
            'purchase-orders.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/purchase-orders/cancel', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'procurement'],
            fn (): array => $this->service->cancelPurchaseOrder($q->body()),
            'purchase-order-detail.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/receiving', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'inventory', 'procurement'],
            fn (array $u): array => $this->service->receivePurchaseOrder($u, $q->body()),
            'purchase-orders.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/business', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->updateBusinessSettings($q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/inventory', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->updateInventorySettings($q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/payments', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->updatePaymentSettings($q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/categories', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->manageCategory('create', $q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/categories/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->manageCategory('update', $q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/categories/archive', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->manageCategory('archive', $q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/units', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->manageUnit(false, $q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/settings/units/update', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin'],
            fn (): array => $this->service->manageUnit(true, $q->body()),
            'settings.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/orders', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'cashier'],
            fn (array $u): array => $this->service->recordOrder($u, $q->body()),
            'orders.html',
        ), $sessionAndCsrfMiddleware);

        $router->post('/orders/cancel', fn (Request $q): Response => $this->handlePost(
            $q,
            ['admin', 'cashier'],
            fn (): array => $this->service->cancelOrder($q->body()),
            'orders.html',
        ), $sessionAndCsrfMiddleware);
    }

    public function loginForm(Request $request): Response
    {
        $user = $this->currentUser($request);
        if ($user !== null) {
            return Response::redirect($request->basePath() . '/' . ScmsService::startPage((string) $user['role']));
        }

        $alert = isset($request->query()['expired']) ? 'expired' : null;
        return Response::html($this->renderer->renderLogin($alert, '', $this->csrfToken($request)));
    }

    public function loginSubmit(Request $request): Response
    {
        $username = is_string($request->input('username')) ? $request->input('username') : '';
        $password = is_string($request->input('password')) ? $request->input('password') : '';

        $auth = $this->service->authenticate($username, $password);
        if (!$auth['ok']) {
            return Response::html(
                $this->renderer->renderLogin($auth['alert'] ?? 'invalid', $username, $this->csrfToken($request)),
                422,
            );
        }

        $user = $auth['user'];
        $session = $this->session($request);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $session->regenerate();
        }
        $session->put('scms_user_id', (string) $user['user_id']);
        $this->services->csrf($session)->rotate();

        return Response::redirect($request->basePath() . '/' . ($auth['redirect'] ?? 'dashboard.html'));
    }

    public function logout(Request $request): Response
    {
        $this->session($request)->destroy();
        return Response::redirect($request->basePath() . '/login.html');
    }

    public function showPage(Request $request, string $page): Response
    {
        $user = $this->currentUser($request);
        if ($user === null) {
            return Response::redirect($request->basePath() . '/login.html');
        }

        $role = (string) $user['role'];
        if (!$this->service->canOpenPage($role, $page)) {
            $html = $this->renderer->renderPage('access-denied.html', $user, $request, $this->csrfToken($request));
            return Response::html($html, 403);
        }

        $flash = $this->pullFlash($request);
        $html = $this->renderer->renderPage($page, $user, $request, $this->csrfToken($request), $flash);

        return Response::html($html);
    }

    /**
     * @param list<string> $allowedRoles
     * @param callable(array<string, mixed>): array{ok: bool, message: string, redirect?: string} $action
     */
    private function handlePost(Request $request, array $allowedRoles, callable $action, string $defaultRedirect): Response
    {
        $user = $this->currentUser($request);
        if ($user === null) {
            return Response::redirect($request->basePath() . '/login.html');
        }

        if (!in_array((string) $user['role'], $allowedRoles, true)) {
            $html = $this->renderer->renderPage('access-denied.html', $user, $request, $this->csrfToken($request));
            return Response::html($html, 403);
        }

        $result = $action($user);
        $session = $this->session($request);
        $session->put('scms_flash', [
            'type' => $result['ok'] ? 'success' : 'error',
            'text' => $result['message'],
        ]);

        $target = $result['redirect'] ?? $defaultRedirect;
        return Response::redirect($request->basePath() . '/' . ltrim($target, '/'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function currentUser(Request $request): ?array
    {
        $session = $this->session($request);
        $userId = $session->get('scms_user_id');
        if (!is_string($userId) || $userId === '') {
            return null;
        }

        $user = $this->service->findUserById($userId);
        if ($user === null || !(bool) $user['is_active']) {
            $session->destroy();
            return null;
        }

        return $user;
    }

    /**
     * @return array{type?: string, text?: string}|null
     */
    private function pullFlash(Request $request): ?array
    {
        $session = $this->session($request);
        $flash = $session->get('scms_flash');
        if (is_array($flash)) {
            $session->forget('scms_flash');
            return $flash;
        }

        return null;
    }

    private function refererPage(Request $request, string $fallback): string
    {
        $ref = $request->header('referer') ?? '';
        if ($ref !== '') {
            $path = (string) parse_url($ref, PHP_URL_PATH);
            $query = (string) parse_url($ref, PHP_URL_QUERY);
            $base = basename($path);
            if (isset(ScmsService::PAGE_ROLES[$base])) {
                return $base . ($query !== '' ? '?' . $query : '');
            }
        }

        return $fallback;
    }

    private function session(Request $request): Session
    {
        $session = $request->attribute('session');
        if (!$session instanceof Session) {
            $session = $this->services->session('staff', $request);
            $session->start();
        }

        return $session;
    }

    private function csrfToken(Request $request): string
    {
        return $this->services->csrf($this->session($request))->token();
    }
}
