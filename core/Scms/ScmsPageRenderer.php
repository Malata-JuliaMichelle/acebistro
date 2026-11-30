<?php

declare(strict_types=1);

namespace Gfh\Core\Scms;

use Gfh\Core\App;
use Gfh\Core\Http\Request;
use Gfh\Core\Scms\Renderer\AdminSettingsRenderer;
use Gfh\Core\Scms\Renderer\DashboardRenderer;
use Gfh\Core\Scms\Renderer\InventoryRenderer;
use Gfh\Core\Scms\Renderer\MenuAndOrderRenderer;
use Gfh\Core\Scms\Renderer\ProcurementRenderer;
use Gfh\Core\Scms\Renderer\ShellAndSharedRenderer;

/**
 * Thin facade over the Ace Bistro SCMS per-domain HTML page renderers.
 * Keeps ScmsController and existing callers decoupled from individual domain renderers.
 */
final class ScmsPageRenderer
{
    private readonly ShellAndSharedRenderer $shell;
    private readonly DashboardRenderer $dashboard;
    private readonly InventoryRenderer $inventory;
    private readonly MenuAndOrderRenderer $menuAndOrders;
    private readonly ProcurementRenderer $procurement;
    private readonly AdminSettingsRenderer $adminSettings;

    public function __construct(
        private readonly App $app,
        ScmsService $service,
    ) {
        $this->shell = new ShellAndSharedRenderer($app, $service);
        $this->dashboard = new DashboardRenderer($service, $this->shell);
        $this->inventory = new InventoryRenderer($service, $this->shell);
        $this->menuAndOrders = new MenuAndOrderRenderer($service, $this->shell);
        $this->procurement = new ProcurementRenderer($service, $this->shell);
        $this->adminSettings = new AdminSettingsRenderer($service, $this->shell);
    }

    public function renderLogin(?string $alert = null, string $username = '', string $csrfToken = ''): string
    {
        return $this->shell->renderLogin($alert, $username, $csrfToken);
    }

    /**
     * @param array<string, mixed> $user
     * @param array{type?: string, text?: string}|null $flash
     */
    public function renderPage(string $page, array $user, Request $request, string $csrfToken, ?array $flash = null): string
    {
        $html = (string) file_get_contents($this->app->path($page));
        $html = $this->shell->applyShell($html, $page, $user, $csrfToken, $flash);

        $html = match ($page) {
            'dashboard.html' => $this->dashboard->populateDashboard($html),
            'profile.html' => $this->adminSettings->populateProfile($html, $user),
            'user-accounts.html' => $this->adminSettings->populateUserAccounts($html, $user, $request),
            'settings.html' => $this->adminSettings->populateSettings($html),
            'inventory.html' => $this->inventory->populateInventory($html, $request),
            'inventory-item.html' => $this->inventory->populateInventoryItem($html, $request),
            'ingredient-edit.html' => $this->inventory->populateIngredientEdit($html, $request),
            'stock-movements.html' => $this->inventory->populateStockMovements($html, $request),
            'menu.html' => $this->menuAndOrders->populateMenu($html, $request),
            'orders.html' => $this->menuAndOrders->populateOrders($html, $request),
            'suppliers.html' => $this->procurement->populateSuppliers($html),
            'supplier-detail.html' => $this->procurement->populateSupplierDetail($html, $request),
            'supplier-price-comparison.html' => $this->procurement->populateSupplierPriceComparison($html),
            'procurement.html' => $this->procurement->populateProcurement($html),
            'purchase-orders.html' => $this->procurement->populatePurchaseOrders($html, $request),
            'purchase-order-detail.html' => $this->procurement->populatePurchaseOrderDetail($html, $request),
            'receiving.html' => $this->procurement->populateReceiving($html),
            'demand.html' => $this->procurement->populateDemand($html),
            default => str_starts_with($page, 'report') ? $this->dashboard->populateReports($html, $page) : $html,
        };

        $html = $this->shell->populateSharedSelectOptions($html);

        return $this->shell->injectCsrfTokens($html, $csrfToken);
    }
}
