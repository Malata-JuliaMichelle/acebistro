<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\Scms\Service\AuthAndUserService;
use Gfh\Core\Scms\Service\InventoryDomainService;
use Gfh\Core\Scms\Service\MenuAndOrderService;
use Gfh\Core\Scms\Service\ProcurementDomainService;
use Gfh\Core\Scms\Service\ScmsRepositorySupport;
use Gfh\Core\Scms\Service\SettingsDomainService;
use Gfh\Core\Scms\Service\StockMovementService;

/**
 * Thin facade over the Ace Bistro SCMS per-domain services.
 * Preserves all public constants and method signatures for controllers, CLI commands, and tests.
 */
final class ScmsService
{
    public const TODAY = '2026-11-06';

    public const ROLE_LABELS = [
        'admin' => 'Administrator / Owner',
        'cashier' => 'Cashier / Service Staff',
        'kitchen' => 'Kitchen Staff / Cook',
        'inventory' => 'Inventory Staff',
        'procurement' => 'Procurement Officer',
    ];

    public const START_PAGES = [
        'admin' => 'dashboard.html',
        'cashier' => 'orders.html',
        'kitchen' => 'inventory.html',
        'inventory' => 'inventory.html',
        'procurement' => 'procurement.html',
    ];

    /** @var array<string, list<string>> */
    public const PAGE_ROLES = [
        'dashboard.html' => ['admin'],
        'orders.html' => ['admin', 'cashier'],
        'menu.html' => ['admin', 'cashier', 'kitchen'],
        'inventory.html' => ['admin', 'kitchen', 'inventory', 'procurement'],
        'inventory-item.html' => ['admin', 'kitchen', 'inventory', 'procurement'],
        'ingredient-new.html' => ['admin', 'inventory'],
        'ingredient-edit.html' => ['admin', 'inventory'],
        'stock-movements.html' => ['admin', 'inventory'],
        'suppliers.html' => ['admin', 'procurement'],
        'supplier-detail.html' => ['admin', 'procurement'],
        'supplier-price-comparison.html' => ['admin', 'procurement'],
        'procurement.html' => ['admin', 'procurement'],
        'purchase-orders.html' => ['admin', 'procurement'],
        'purchase-order-detail.html' => ['admin', 'procurement'],
        'receiving.html' => ['admin', 'inventory', 'procurement'],
        'demand.html' => ['admin', 'procurement'],
        'reports.html' => ['admin', 'inventory', 'procurement'],
        'report-dish-ranking.html' => ['admin'],
        'report-expiry-wastage.html' => ['admin', 'inventory'],
        'report-ingredient-usage.html' => ['admin', 'inventory'],
        'report-inventory-status.html' => ['admin', 'inventory'],
        'report-low-stock.html' => ['admin', 'inventory'],
        'report-pending-orders.html' => ['admin', 'procurement'],
        'report-purchase-history.html' => ['admin', 'procurement'],
        'report-sales-trend.html' => ['admin'],
        'report-suggested-purchases.html' => ['admin', 'procurement'],
        'report-supplier-prices.html' => ['admin', 'procurement'],
        'user-accounts.html' => ['admin'],
        'role-permissions.html' => ['admin'],
        'settings.html' => ['admin'],
        'profile.html' => ['admin', 'cashier', 'kitchen', 'inventory', 'procurement'],
        'access-denied.html' => ['admin', 'cashier', 'kitchen', 'inventory', 'procurement'],
        'not-found.html' => ['admin', 'cashier', 'kitchen', 'inventory', 'procurement'],
    ];

    private readonly ScmsRepositorySupport $support;
    private readonly AuthAndUserService $auth;
    private readonly InventoryDomainService $inventory;
    private readonly StockMovementService $stockMovements;
    private readonly MenuAndOrderService $menuAndOrders;
    private readonly ProcurementDomainService $procurement;
    private readonly SettingsDomainService $settingsService;

    public function __construct(
        private readonly ScmsDatabase $db,
        string $publicDishDir = '',
    ) {
        $this->support = new ScmsRepositorySupport($this->db);
        $this->auth = new AuthAndUserService($this->support);
        $this->inventory = new InventoryDomainService($this->support);
        $this->stockMovements = new StockMovementService($this->support);
        $this->menuAndOrders = new MenuAndOrderService($this->support, $this->stockMovements, $publicDishDir);
        $this->procurement = new ProcurementDomainService($this->support);
        $this->settingsService = new SettingsDomainService($this->support);
    }

    public function pdo(): \PDO
    {
        return $this->db->pdo();
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? 'Staff';
    }

    public static function startPage(string $role): string
    {
        return self::START_PAGES[$role] ?? 'login.html';
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $out = '';
        foreach ($parts as $p) {
            if ($p !== '') {
                $out .= mb_strtoupper(mb_substr($p, 0, 1));
            }
            if (mb_strlen($out) >= 2) {
                break;
            }
        }

        return $out !== '' ? $out : 'AB';
    }

    public function canOpenPage(string $role, string $page): bool
    {
        $allowed = self::PAGE_ROLES[$page] ?? null;
        return $allowed !== null && in_array($role, $allowed, true);
    }

    /** @return array<string, mixed>|null */
    public function findUserById(string $userId): ?array
    {
        return $this->auth->findUserById($userId);
    }

    /** @return array{ok: bool, alert?: string, user?: array<string, mixed>, redirect?: string} */
    public function authenticate(string $username, string $password): array
    {
        return $this->auth->authenticate($username, $password);
    }

    /** @return array<string, string> */
    public function settings(): array
    {
        return $this->support->settings();
    }

    /** @return array<string, mixed> */
    public function alertCounts(): array
    {
        return $this->inventory->alertCounts();
    }

    /** @return list<array<string, mixed>> */
    public function ingredientsWithStock(bool $includeInactive = false): array
    {
        return $this->inventory->ingredientsWithStock($includeInactive);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function updateAccount(array $actor, array $input): array
    {
        return $this->auth->updateAccount($actor, $input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function changePassword(array $actor, array $input): array
    {
        return $this->auth->changePassword($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function createUser(array $input): array
    {
        return $this->auth->createUser($input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function updateUser(array $actor, array $input): array
    {
        return $this->auth->updateUser($actor, $input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function setUserStatus(array $actor, array $input): array
    {
        return $this->auth->setUserStatus($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function resetUserPassword(array $input): array
    {
        return $this->auth->resetUserPassword($input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function deleteUser(array $actor, array $input): array
    {
        return $this->auth->deleteUser($actor, $input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function createIngredient(array $actor, array $input): array
    {
        return $this->inventory->createIngredient($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updateIngredient(array $input): array
    {
        return $this->inventory->updateIngredient($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function archiveOrStatusIngredient(array $input): array
    {
        return $this->inventory->archiveOrStatusIngredient($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updateReorderLevel(array $input): array
    {
        return $this->inventory->updateReorderLevel($input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function stockIn(array $actor, array $input): array
    {
        return $this->stockMovements->stockIn($actor, $input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function stockDeduction(array $actor, array $input, bool $isWastage): array
    {
        return $this->stockMovements->stockDeduction($actor, $input, $isWastage);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function stockCount(array $actor, array $input): array
    {
        return $this->stockMovements->stockCount($actor, $input);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $files @return array<string, mixed> */
    public function saveMenuItem(array $input, array $files, bool $isUpdate): array
    {
        return $this->menuAndOrders->saveMenuItem($input, $files, $isUpdate);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function deleteMenuItem(array $input): array
    {
        return $this->menuAndOrders->deleteMenuItem($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function saveSupplier(array $input, bool $isUpdate): array
    {
        return $this->procurement->saveSupplier($input, $isUpdate);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function deleteSupplier(array $input): array
    {
        return $this->procurement->deleteSupplier($input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function createPurchaseOrder(array $actor, array $input): array
    {
        return $this->procurement->createPurchaseOrder($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function cancelPurchaseOrder(array $input): array
    {
        return $this->procurement->cancelPurchaseOrder($input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function receivePurchaseOrder(array $actor, array $input): array
    {
        return $this->procurement->receivePurchaseOrder($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updateBusinessSettings(array $input): array
    {
        return $this->settingsService->updateBusinessSettings($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updateInventorySettings(array $input): array
    {
        return $this->settingsService->updateInventorySettings($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function updatePaymentSettings(array $input): array
    {
        return $this->settingsService->updatePaymentSettings($input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function manageCategory(string $action, array $input): array
    {
        return $this->settingsService->manageCategory($action, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function manageUnit(bool $isUpdate, array $input): array
    {
        return $this->settingsService->manageUnit($isUpdate, $input);
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $input @return array<string, mixed> */
    public function recordOrder(array $actor, array $input): array
    {
        return $this->menuAndOrders->recordOrder($actor, $input);
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    public function cancelOrder(array $input): array
    {
        return $this->menuAndOrders->cancelOrder($input);
    }
}
