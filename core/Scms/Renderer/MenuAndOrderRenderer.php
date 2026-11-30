<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\Http\Request;
use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Renders menu.html and orders.html using exact Decimal arithmetic.
 */
final class MenuAndOrderRenderer
{
    public function __construct(
        private readonly ScmsService $service,
        private readonly ShellAndSharedRenderer $shell,
    ) {
    }

    public function populateMenu(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $catFilter = trim((string) ($request->query()['category'] ?? 'all'));
        if ($catFilter === '') {
            $catFilter = 'all';
        }

        $ings = [];
        foreach ($this->service->ingredientsWithStock(true) as $ing) {
            $ings[(string) $ing['ingredient_id']] = $ing;
        }

        $dishes = $pdo->query('SELECT * FROM menu_item WHERE is_active = true ORDER BY item_id ASC')->fetchAll();
        $recStmt = $pdo->prepare('SELECT * FROM recipe_item WHERE item_id = :id');

        $catCounts = ['all' => count($dishes)];
        foreach ($dishes as $d) {
            $c = (string) $d['category'];
            $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
        }
        $catButtons = ['all' => 'All', 'Rice Meals' => 'Rice Meals', 'Snacks & Noodles' => 'Snacks &amp; Noodles', 'Beverages' => 'Beverages', 'Desserts' => 'Desserts'];
        foreach ($catButtons as $cKey => $cText) {
            $pressed = $catFilter === $cKey ? 'true' : 'false';
            $cnt = $catCounts[$cKey] ?? 0;
            $valAttr = $cKey === 'Snacks & Noodles' ? 'Snacks &amp; Noodles' : $cKey;
            $html = (string) preg_replace(
                '#<button type="submit" form="filter-menu" name="category" value="' . preg_quote($valAttr, '#') . '" aria-pressed="[^"]*">[^<]*</button>#',
                '<button type="submit" form="filter-menu" name="category" value="' . $valAttr . '" aria-pressed="' . $pressed . '">' . $cText . ' (' . $cnt . ')</button>',
                $html,
                1,
            );
        }

        $rowsHtml = [];
        foreach ($dishes as $d) {
            if ($catFilter !== 'all' && $d['category'] !== $catFilter) {
                continue;
            }
            $code = (string) $d['item_id'];
            $title = (string) $d['name'];
            $cat = (string) $d['category'];
            $priceCents = ScmsMoneyQty::dbMoneyToCents($d['price']);
            $price = ScmsMoneyQty::formatMoneyTrimmed($priceCents);
            $prep = (int) $d['prep_minutes'];
            $avail = (bool) $d['availability'] ? 1 : 0;
            $img = (string) $d['image_path'];

            $recStmt->execute(['id' => $code]);
            $recipes = $recStmt->fetchAll();

            $recParts = [];
            $costCents = 0;
            $minServings = null;
            $limitedBy = '';
            foreach ($recipes as $r) {
                $iId = (string) $r['ingredient_id'];
                $ing = $ings[$iId] ?? null;
                if ($ing === null) {
                    continue;
                }
                $qtyTenThou = ScmsMoneyQty::dbRecipeToTenThou($r['quantity_used']);
                $uStockMilli = (int) $ing['usable_milli'];
                $uStockTenThou = $uStockMilli * 10;
                $costCents += ScmsMoneyQty::lineCostFromRecipe($qtyTenThou, ScmsMoneyQty::dbMoneyToCents($ing['unit_cost']));
                $possible = $qtyTenThou > 0 ? intdiv($uStockTenThou, $qtyTenThou) : 999;
                if ($minServings === null || $possible < $minServings) {
                    $minServings = $possible;
                    $limitedBy = mb_strtolower((string) $ing['name']);
                }
                $recParts[] = implode('|', [
                    $iId,
                    (string) $ing['name'],
                    ScmsMoneyQty::formatRecipeTrimmed($qtyTenThou),
                    (string) $ing['unit'],
                    ScmsMoneyQty::formatQtyTrimmed($uStockMilli),
                    (string) $r['note'],
                ]);
            }

            $servings = $minServings ?? 0;
            $short = $servings === 0 ? '1' : '0';
            $costFmt = '₱' . ScmsMoneyQty::formatPesosWithCents($costCents);

            if ($avail === 0 || $servings === 0) {
                $badge = '<span class="badge badge-red">Unavailable</span>';
                if ($servings === 0 && $limitedBy !== '') {
                    $badge .= '<span class="mt-1 note-block">Out of ' . $v->e($limitedBy) . '</span>';
                }
            } elseif ($servings <= 12) {
                $badge = '<span class="badge badge-amber">Only ' . $servings . ' left</span>';
            } else {
                $badge = '<span class="badge badge-slate">Available</span>';
            }

            $rowsHtml[] = '<tr data-row data-code="' . $v->e($code) . '" data-title="' . $v->e($title) . '" data-category="' . $v->e($cat) . '" data-price="' . $v->e($price) . '" data-prep="' . $prep . '" data-available="' . $avail . '" data-image="' . $v->e($img) . '" data-cost="' . $v->e($costFmt) . '" data-servings="' . $servings . '" data-short="' . $short . '" data-limited="' . $v->e($limitedBy) . '" data-recipe="' . $v->e(implode(';', $recParts)) . '">'
                . '<td><img src="' . $v->e($img) . '" alt="" width="48" height="48" class="dish-thumb"></td>'
                . '<th scope="row"><span class="font-semibold text-slate-900">' . $v->e($title) . '</span></th>'
                . '<td>' . $v->e($cat) . '</td>'
                . '<td class="num">₱' . $v->e($price) . '</td>'
                . '<td class="num whitespace-nowrap">' . $prep . ' min</td>'
                . '<td class="num">' . count($recParts) . '</td>'
                . '<td class="num">' . $servings . '</td>'
                . '<td>' . $badge . '</td>'
                . '<td class="num"><button type="button" data-row-dialog="dish-dialog" class="btn btn-secondary btn-sm" aria-label="Open recipe of ' . $v->e($title) . '">Recipe</button></td>'
                . '</tr>';
        }

        return (string) preg_replace(
            '#(<table class="table">\s*<caption class="sr-only">Dishes with picture.*?<tbody>).*?(</tbody>)#s',
            '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}',
            $html,
            1,
        );
    }

    public function populateOrders(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $orderType = trim((string) ($request->query()['order_type'] ?? ''));
        $q = trim((string) ($request->query()['q'] ?? ''));
        $statusFilter = trim((string) ($request->query()['status'] ?? 'all'));
        if ($statusFilter === '') {
            $statusFilter = 'all';
        }

        $orders = $pdo->query(
            'SELECT o.*, u.name AS user_name FROM customer_order o LEFT JOIN user_account u ON u.user_id = o.user_id ORDER BY o.order_id DESC',
        )->fetchAll();

        $totalOrders = 0;
        $completedOrders = 0;
        $cancelledOrders = 0;
        $totalSalesCents = 0;
        foreach ($orders as $o) {
            if ($orderType !== '' && $o['order_type'] !== $orderType) {
                continue;
            }
            if ($q !== '') {
                $hay = mb_strtolower($o['order_id'] . ' ' . $o['lines_summary']);
                if (!str_contains($hay, mb_strtolower($q))) {
                    continue;
                }
            }
            $totalOrders++;
            if ($o['status'] === 'completed') {
                $completedOrders++;
                $totalSalesCents += ScmsMoneyQty::dbMoneyToCents($o['total']);
            } else {
                $cancelledOrders++;
            }
        }

        $html = (string) preg_replace('#(<button type="submit" form="filter-orders" name="status" value="all"[^>]*>\s*<span[^>]*>Orders</span>\s*<span class="kpi-value mt-2 block">)[^<]*(</span>)#s', '${1}' . $totalOrders . '${2}', $html, 1);
        $html = (string) preg_replace('#(<button type="submit" form="filter-orders" name="status" value="completed"[^>]*>\s*<span[^>]*>Completed</span>\s*<span class="kpi-value mt-2 block">)[^<]*(</span>)#s', '${1}' . $completedOrders . '${2}', $html, 1);
        $html = (string) preg_replace('#(<button type="submit" form="filter-orders" name="status" value="cancelled"[^>]*>\s*<span[^>]*>Cancelled</span>\s*<span class="kpi-value mt-2 block">)[^<]*(</span>)#s', '${1}' . $cancelledOrders . '${2}', $html, 1);
        $html = (string) preg_replace('#(<button type="submit" form="filter-orders" name="status" value="sales"[^>]*>\s*<span[^>]*>Sales</span>\s*<span class="kpi-value mt-2 block">)[^<]*(</span>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($totalSalesCents) . '${2}', $html, 1);

        $filtered = array_values(array_filter($orders, static function (array $o) use ($orderType, $q, $statusFilter): bool {
            if ($orderType !== '' && $o['order_type'] !== $orderType) {
                return false;
            }
            if ($statusFilter === 'completed' || $statusFilter === 'sales') {
                if ($o['status'] !== 'completed') {
                    return false;
                }
            } elseif ($statusFilter === 'cancelled' && $o['status'] !== 'cancelled') {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($o['order_id'] . ' ' . $o['lines_summary']);
                if (!str_contains($hay, mb_strtolower($q))) {
                    return false;
                }
            }
            return true;
        }));

        $rowsHtml = [];
        foreach (array_slice($filtered, 0, 20) as $o) {
            $code = (string) $o['order_id'];
            $ordTs = strtotime((string) $o['ordered_at']);
            $when = $ordTs !== false ? date('M j, Y, g:i A', $ordTs) : (string) $o['ordered_at'];
            $shortWhen = $ordTs !== false ? date('M j, g:i A', $ordTs) : str_replace(', 2026', '', $when);
            $typeLabel = $o['order_type'] === 'take-out' ? 'Take-out' : 'Dine-in';
            $by = (string) ($o['user_name'] ?: 'Cashier');
            $st = (string) $o['status'];
            $tot = ScmsMoneyQty::formatMoneyTrimmed(ScmsMoneyQty::dbMoneyToCents($o['total']));
            $payMethod = (string) $o['payment_method'];
            $payDialog = $st === 'cancelled' ? 'None (order cancelled)' : "{$payMethod}, ₱{$tot}";
            $badge = $st === 'completed' ? '<span class="badge badge-slate">Completed</span>' : '<span class="badge badge-slate">Cancelled</span>';

            $rowsHtml[] = '<tr data-row data-code="' . $v->e($code) . '" data-when="' . $v->e($when) . '" data-type="' . $v->e($typeLabel) . '" data-by="' . $v->e($by) . '" data-status="' . $v->e($st) . '" data-payment="' . $v->e($payDialog) . '" data-total="' . $v->e($tot) . '" data-lines="' . $v->e($o['lines_data']) . '">'
                . '<th scope="row"><span class="font-semibold text-slate-900">' . $v->e($code) . '</span><span class="cell-sub">' . $v->e($shortWhen) . '</span></th>'
                . '<td>' . $v->e($typeLabel) . '</td>'
                . '<td class="cell-items">' . $v->e($o['lines_summary']) . '</td>'
                . '<td class="num">₱' . $v->e($tot) . '</td>'
                . '<td>' . $v->e($payMethod) . '</td>'
                . '<td>' . $badge . '</td>'
                . '<td class="num"><button type="button" data-row-dialog="order-detail" class="btn btn-secondary btn-sm" aria-label="View order ' . $v->e($code) . '">View</button></td>'
                . '</tr>';
        }

        $html = (string) preg_replace(
            '#(<table class="table">\s*<caption class="sr-only">Order records, newest first\. Read-only\.</caption>.*?<tbody>).*?(</tbody>)#s',
            '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}',
            $html,
            1,
        );
        $totalFiltered = count($filtered);
        $fromNum = $totalFiltered === 0 ? 0 : 1;
        $toNum = min($totalFiltered, count($rowsHtml));

        return (string) preg_replace(
            '#Showing <strong>[^<]*</strong> of <strong>[^<]*</strong> orders#',
            'Showing <strong>' . $fromNum . '–' . $toNum . '</strong> of <strong>' . $totalFiltered . '</strong> orders',
            $html,
            1,
        );
    }
}
