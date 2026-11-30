<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\Http\Request;
use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Renders suppliers.html, supplier-detail.html, supplier-price-comparison.html,
 * procurement.html, purchase-orders.html, purchase-order-detail.html, receiving.html, and demand.html.
 */
final class ProcurementRenderer
{
    public function __construct(
        private readonly ScmsService $service,
        private readonly ShellAndSharedRenderer $shell,
    ) {
    }

    public function populateSuppliers(string $html): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $suppliers = $pdo->query('SELECT * FROM supplier WHERE is_active = true ORDER BY supplier_id ASC')->fetchAll();
        $itemCntStmt = $pdo->prepare('SELECT COUNT(*) FROM supplier_item WHERE supplier_id = :id');
        $openPoStmt = $pdo->prepare("SELECT po_id, status, expected_date FROM purchase_order WHERE supplier_id = :id AND status IN ('draft', 'sent', 'partial') ORDER BY po_id DESC");

        $rowsHtml = [];
        foreach ($suppliers as $s) {
            $sId = (string) $s['supplier_id'];
            $itemCntStmt->execute(['id' => $sId]);
            $itemCnt = (int) $itemCntStmt->fetchColumn();

            $openPoStmt->execute(['id' => $sId]);
            $openPos = $openPoStmt->fetchAll();

            if ($openPos === []) {
                $poCell = '<span class="text-slate-600">None</span>';
            } else {
                $poItems = [];
                foreach ($openPos as $po) {
                    $st = (string) $po['status'];
                    $stBadge = $this->shell->statusBadge('po', $st);
                    $poItems[] = '<li class="flex flex-wrap items-center gap-x-2 gap-y-1" data-id="' . $v->e($po['po_id']) . '"><a href="purchase-order-detail.html?id=' . $v->e($po['po_id']) . '" class="link">' . $v->e($po['po_id']) . '</a> ' . $stBadge . '</li>';
                }
                $poCell = '<span class="font-semibold tabular text-slate-900">' . count($openPos) . '</span><ul class="mt-1 space-y-1 text-[13px]">' . implode('', $poItems) . '</ul>';
            }

            $lead = (int) $s['lead_time_days'];
            $leadStr = $lead === 1 ? '1 day' : $lead . ' days';

            $rowsHtml[] = '<tr data-id="' . $v->e($sId) . '">'
                . '<th scope="row"><a href="supplier-detail.html?id=' . $v->e($sId) . '" class="link">' . $v->e($s['name']) . '</a><span class="cell-sub">' . $v->e($s['address']) . '</span></th>'
                . '<td>' . $v->e($s['contact']) . '<span class="note-block">' . $v->e($s['phone']) . '</span></td>'
                . '<td class="num">' . $itemCnt . '</td>'
                . '<td class="num">' . $v->e($leadStr) . '</td>'
                . '<td>' . $poCell . '</td>'
                . '<td class="num"><span class="inline-flex gap-2"><a href="supplier-detail.html?id=' . $v->e($sId) . '" class="btn btn-secondary btn-sm">View</a><button type="button" data-dialog-open="edit-' . $v->e($sId) . '" data-roles="admin procurement" class="btn btn-secondary btn-sm">Edit</button></span></td>'
                . '</tr>';
        }

        return (string) preg_replace('#(<section class="card mt-6 min-w-0" aria-labelledby="suppliers-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}', $html, 1);
    }

    public function populateSupplierDetail(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();
        $supId = trim((string) ($request->query()['id'] ?? ''));

        $stmt = $pdo->prepare('SELECT * FROM supplier WHERE supplier_id = :id');
        $stmt->execute(['id' => $supId]);
        $sup = $stmt->fetch();
        if (!is_array($sup)) {
            $sup = $pdo->query('SELECT * FROM supplier WHERE is_active = true ORDER BY supplier_id ASC LIMIT 1')->fetch();
        }
        if (!is_array($sup)) {
            $html = (string) preg_replace('#<h1 class="page-title">[^<]*</h1>#', '<h1 class="page-title">No supplier found</h1>', $html, 1);
            return (string) preg_replace('#(<tbody>).*?(</tbody>)#s', '${1}<tr><td colspan="6" class="py-4 text-center text-sm text-slate-600">No supplier data available.</td></tr>${2}', $html);
        }

        $sId = (string) $sup['supplier_id'];
        $sName = (string) $sup['name'];
        $html = str_replace('SUP-01', $v->e($sId), $html);
        $html = (string) preg_replace('#<h1 class="page-title">[^<]*</h1>#', '<h1 class="page-title">' . $v->e($sName) . '</h1>', $html, 1);

        $itemStmt = $pdo->prepare('SELECT si.*, i.name AS ingredient_name, i.unit FROM supplier_item si JOIN ingredient i ON i.ingredient_id = si.ingredient_id WHERE si.supplier_id = :id ORDER BY i.name ASC');
        $itemStmt->execute(['id' => $sId]);
        $itemRows = [];
        foreach ($itemStmt->fetchAll() as $it) {
            $priceFmt = ScmsMoneyQty::formatPesosWithCents(ScmsMoneyQty::dbMoneyToCents($it['unit_price']));
            $itemRows[] = '<tr><th scope="row"><a href="inventory-item.html?id=' . $v->e($it['ingredient_id']) . '" class="link">' . $v->e($it['ingredient_name']) . '</a></th><td>' . $v->e($it['unit']) . '</td><td class="num">₱' . $v->e($priceFmt) . '</td><td>' . $v->e($it['effective_date']) . '</td><td>—</td></tr>';
        }

        return (string) preg_replace(
            '#(<table class="table">.*?<tbody>).*?(</tbody>)#s',
            '${1}' . "\n" . ($itemRows !== [] ? implode("\n", $itemRows) : '<tr><td colspan="5" class="py-4 text-center text-sm text-slate-600">No items linked to this supplier yet.</td></tr>') . "\n" . '${2}',
            $html,
            1,
        );
    }

    public function populateSupplierPriceComparison(string $html): string
    {
        $cnt = (int) $this->service->pdo()->query('SELECT COUNT(*) FROM (SELECT ingredient_id FROM supplier_item GROUP BY ingredient_id HAVING COUNT(*) > 1) t')->fetchColumn();
        if ($cnt === 0) {
            return (string) preg_replace('#(<table class="table">.*?<tbody>).*?(</tbody>)#s', '${1}<tr><td colspan="6" class="py-6 text-center text-sm text-slate-600">No ingredients with multiple supplier offers yet.</td></tr>${2}', $html);
        }

        return $html;
    }

    public function populatePurchaseOrders(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $statusFilter = trim((string) ($request->query()['status'] ?? 'all'));
        if ($statusFilter === '') {
            $statusFilter = 'all';
        }
        $q = trim((string) ($request->query()['q'] ?? ''));
        $perPage = (int) ($request->query()['per_page'] ?? 20);
        if (!in_array($perPage, [20, 50, 100], true)) {
            $perPage = 20;
        }
        $page = max(1, (int) ($request->query()['page'] ?? 1));

        $allPos = $pdo->query('SELECT po.*, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id ORDER BY po.po_id DESC')->fetchAll();

        $counts = ['all' => count($allPos), 'pending' => 0, 'draft' => 0, 'sent' => 0, 'partial' => 0, 'received' => 0, 'cancelled' => 0];
        $pendingCents = 0;
        $receivedCents = 0;
        $receiptCnt = 0;
        $overdueCnt = 0;
        $overdueSub = 'No overdue orders';
        $nextDeliv = '—';
        $nextDelivDate = '';
        $nextDelivSub = 'No upcoming deliveries';

        foreach ($allPos as $po) {
            $st = (string) $po['status'];
            $counts[$st] = ($counts[$st] ?? 0) + 1;
            if (in_array($st, ['draft', 'sent', 'partial'], true)) {
                $counts['pending']++;
                $pendingCents += ScmsMoneyQty::dbMoneyToCents($po['total_ordered']);
                $exp = (string) ($po['expected_date'] ?? '');
                if ($exp !== '' && $exp < ScmsService::TODAY) {
                    $overdueCnt++;
                    $overdueSub = $po['po_id'] . ', was due ' . date('M j', (int) strtotime($exp));
                } elseif ($exp !== '' && $exp >= ScmsService::TODAY) {
                    if ($nextDelivDate === '' || $exp < $nextDelivDate) {
                        $nextDelivDate = $exp;
                        $nextDeliv = date('M j', (int) strtotime($exp));
                        $nextDelivSub = $po['po_id'] . ' · ' . $po['supplier_name'];
                    }
                }
            }
            $recCents = ScmsMoneyQty::dbMoneyToCents($po['total_received']);
            if (in_array($st, ['received', 'partial'], true) && $recCents > 0) {
                $receivedCents += $recCents;
                $receiptCnt++;
            }
        }

        $html = (string) preg_replace('#(<p class="label-sm">Pending orders</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $counts['pending'] . '${2}₱' . ScmsMoneyQty::formatWholePesos($pendingCents) . ' · Draft, Sent or Partially received${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Overdue</p>\s*<p class="kpi-value mt-1[^"]*">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $overdueCnt . '${2}' . $v->e($overdueSub) . '${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Next delivery</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $v->e($nextDeliv) . '${2}' . $v->e($nextDelivSub) . '${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Received · all orders on this list</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($receivedCents) . '${2}' . $receiptCnt . ' ' . ($receiptCnt === 1 ? 'receipt' : 'receipts') . '${3}', $html, 1);

        $btnLabels = ['all' => 'All', 'pending' => 'Pending', 'draft' => 'Draft', 'sent' => 'Sent', 'partial' => 'Partially received', 'received' => 'Received', 'cancelled' => 'Cancelled'];
        foreach ($btnLabels as $sKey => $sLabel) {
            $pressed = $statusFilter === $sKey ? 'true' : 'false';
            $cnt = $counts[$sKey] ?? 0;
            $html = (string) preg_replace('#<button type="submit" form="filter-po" name="status" value="' . $sKey . '" aria-pressed="[^"]*">[^<]*</button>#', '<button type="submit" form="filter-po" name="status" value="' . $sKey . '" aria-pressed="' . $pressed . '">' . $sLabel . ' ' . $cnt . '</button>', $html, 1);
        }

        $filtered = array_values(array_filter($allPos, static function (array $po) use ($statusFilter, $q): bool {
            $st = (string) $po['status'];
            $matchStatus = match ($statusFilter) {
                'all' => true,
                'pending' => in_array($st, ['draft', 'sent', 'partial'], true),
                default => $st === $statusFilter,
            };
            if (!$matchStatus) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($po['po_id'] . ' ' . $po['supplier_name']);
                if (!str_contains($hay, mb_strtolower($q))) {
                    return false;
                }
            }
            return true;
        }));

        $offset = ($page - 1) * $perPage;
        $pageRows = array_slice($filtered, $offset, $perPage);

        $rowsHtml = [];
        foreach ($pageRows as $po) {
            $poId = (string) $po['po_id'];
            $supId = (string) $po['supplier_id'];
            $supName = (string) $po['supplier_name'];
            $st = (string) $po['status'];
            $totCents = ScmsMoneyQty::dbMoneyToCents($po['total_ordered']);
            $recCents = ScmsMoneyQty::dbMoneyToCents($po['total_received']);
            $exp = (string) ($po['expected_date'] ?? '');
            $ordFmt = date('M j', (int) strtotime((string) $po['order_date']));
            $expFmt = $exp !== '' ? date('M j', (int) strtotime($exp)) : '—';

            $totCell = '₱' . ScmsMoneyQty::formatWholePesos($totCents);
            if ($recCents > 0) {
                $totCell .= '<span class="cell-sub">received ₱' . ScmsMoneyQty::formatWholePesos($recCents) . '</span>';
            }

            $badge = $this->shell->statusBadge('po', $st);
            if (in_array($st, ['draft', 'sent', 'partial'], true) && $exp !== '' && $exp < ScmsService::TODAY) {
                $badge .= '<span class="mt-1 block"><span class="inline-flex items-center text-[13px] font-semibold tone-amber">Overdue · was due ' . $v->e($expFmt) . '</span></span>';
            }

            $actionHtml = '<a href="purchase-order-detail.html?id=' . $v->e($poId) . '" class="btn btn-secondary btn-sm">View</a>';
            if (in_array($st, ['sent', 'partial'], true)) {
                $actionHtml = '<span class="inline-flex gap-2">' . $actionHtml . '<a href="receiving.html" class="btn btn-secondary btn-sm">Receive</a></span>';
            }

            $rowsHtml[] = '<tr data-id="' . $v->e($poId) . '">'
                . '<th scope="row"><a href="purchase-order-detail.html?id=' . $v->e($poId) . '" class="link">' . $v->e($poId) . '</a></th>'
                . '<td><a href="supplier-detail.html?id=' . $v->e($supId) . '" class="link">' . $v->e($supName) . '</a></td>'
                . '<td class="col-md whitespace-nowrap">' . $v->e($ordFmt) . '</td>'
                . '<td class="col-sm whitespace-nowrap">' . $v->e($expFmt) . '</td>'
                . '<td class="num whitespace-nowrap">' . $totCell . '</td>'
                . '<td>' . $badge . '</td>'
                . '<td class="text-right">' . $actionHtml . '</td>'
                . '</tr>';
        }

        $html = (string) preg_replace('#(<section class="card mt-4 min-w-0 md:mt-6" aria-labelledby="pos-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}', $html, 1);

        $totalFiltered = count($filtered);
        $fromNum = $totalFiltered === 0 ? 0 : $offset + 1;
        $toNum = min($totalFiltered, $offset + count($pageRows));

        return (string) preg_replace(
            '#Showing <strong>[^<]*</strong> of <strong>[^<]*</strong> purchase orders#',
            'Showing <strong>' . $fromNum . '–' . $toNum . '</strong> of <strong>' . $totalFiltered . '</strong> purchase orders',
            $html,
            1,
        );
    }

    public function populatePurchaseOrderDetail(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $poId = trim((string) ($request->query()['id'] ?? 'PO-2026-0030'));
        $stmt = $this->service->pdo()->prepare(
            'SELECT po.*, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id WHERE po.po_id = :id',
        );
        $stmt->execute(['id' => $poId]);
        $po = $stmt->fetch();
        if (!is_array($po)) {
            return $html;
        }

        $html = str_replace('PO-2026-0030', $v->e($poId), $html);
        $canCancel = in_array((string) $po['status'], ['draft', 'sent'], true) && ScmsMoneyQty::dbMoneyToCents($po['total_received']) <= 0;
        if ($canCancel) {
            $html = str_replace('disabled aria-disabled="true">Cancel purchase order</button>', '>Cancel purchase order</button>', $html);
        }

        return $html;
    }

    public function populateProcurement(string $html): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $ings = $this->service->ingredientsWithStock();
        $bySup = [];
        $urgentCnt = 0;
        $soonCnt = 0;
        $estCostTotalCents = 0;
        $itemsToBuy = 0;

        foreach ($ings as $ing) {
            $sk = (string) $ing['status_key'];
            if (!in_array($sk, ['out', 'critical', 'low'], true)) {
                continue;
            }
            $reorderMilli = ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']);
            $usableMilli = (int) $ing['usable_milli'];
            $toBuyMilli = ScmsMoneyQty::suggestedOrderQtyMilli($reorderMilli, $usableMilli);
            $uCostCents = ScmsMoneyQty::dbMoneyToCents($ing['unit_cost']);
            $lineCostCents = ScmsMoneyQty::lineCostFromMilli($toBuyMilli, $uCostCents);
            $estCostTotalCents += $lineCostCents;
            $itemsToBuy++;
            if (in_array($sk, ['out', 'critical'], true)) {
                $urgentCnt++;
            } else {
                $soonCnt++;
            }
            $supId = (string) ($ing['preferred_supplier_id'] ?: 'SUP-NONE');
            $supName = (string) ($ing['supplier_name'] ?: 'Unassigned Supplier');
            if (!isset($bySup[$supId])) {
                $bySup[$supId] = ['id' => $supId, 'name' => $supName, 'items' => [], 'subtotal_cents' => 0];
            }
            $bySup[$supId]['items'][] = $ing + ['to_buy_milli' => $toBuyMilli, 'line_cost_cents' => $lineCostCents];
            $bySup[$supId]['subtotal_cents'] += $lineCostCents;
        }

        $pendingStats = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_ordered), 0)::numeric(12,2) AS val FROM purchase_order WHERE status IN ('draft', 'sent', 'partial')")->fetch();
        $poCnt = (int) ($pendingStats['cnt'] ?? 0);
        $poValCents = ScmsMoneyQty::dbMoneyToCents($pendingStats['val'] ?? '0');

        $html = (string) preg_replace('#(<p class="label-sm">Items to buy</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $itemsToBuy . '${2}' . $urgentCnt . ' urgent, ' . $soonCnt . ' soon${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Estimated cost</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($estCostTotalCents) . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Suppliers</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . count($bySup) . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Pending purchase orders</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $poCnt . '${2}₱' . ScmsMoneyQty::formatWholePesos($poValCents) . '${3}', $html, 1);

        $sectionsHtml = [];
        foreach ($bySup as $grp) {
            $sId = $grp['id'];
            $sName = $grp['name'];
            $subCnt = count($grp['items']);
            $subTot = ScmsMoneyQty::formatWholePesos($grp['subtotal_cents']);
            $rows = [];
            foreach ($grp['items'] as $it) {
                $iId = (string) $it['ingredient_id'];
                $iName = (string) $it['name'];
                $iUnit = (string) $it['unit'];
                $uCostCents = ScmsMoneyQty::dbMoneyToCents($it['unit_cost']);
                $uCostTrimmed = ScmsMoneyQty::formatMoneyTrimmed($uCostCents);
                $qty = ScmsMoneyQty::formatQtyTrimmed((int) $it['to_buy_milli']);
                $lCost = ScmsMoneyQty::formatWholePesos((int) $it['line_cost_cents']);
                $prioBadge = in_array($it['status_key'], ['out', 'critical'], true) ? '<span class="badge badge-red">Urgent</span>' : '<span class="badge badge-amber">Soon</span>';
                $rows[] = '<tr data-id="' . $v->e($iId) . '" data-calc-row data-unit-price="' . $v->e($uCostTrimmed) . '">'
                    . '<td class="w-10"><label class="-m-3 flex h-11 w-11 cursor-pointer items-center justify-center"><input type="checkbox" data-calc-include name="ingredient_id[]" value="' . $v->e($iId) . '" checked class="h-5 w-5 accent-[#15803D]"></label></td>'
                    . '<th scope="row"><span class="block">' . $v->e($iName) . '</span><span class="block text-[13px] font-normal text-slate-700">' . $v->e(ScmsMoneyQty::formatQtyTrimmed((int) $it['usable_milli']) . ' ' . $iUnit . ' in stock') . '</span></th>'
                    . '<td class="col-md text-sm"><span class="text-slate-600">None</span></td>'
                    . '<td class="num"><input id="qty-' . $v->e($iId) . '" name="quantity[]" type="number" data-calc-qty inputmode="decimal" min="0" step="any" value="' . $v->e($qty) . '" class="input !w-24 text-right tabular"><span class="ml-1 text-sm text-slate-700">' . $v->e($iUnit) . '</span></td>'
                    . '<td class="num col-sm">₱' . ScmsMoneyQty::formatPesosWithCents($uCostCents) . '<input type="hidden" name="unit_cost[]" value="' . $v->e($uCostTrimmed) . '"></td>'
                    . '<td class="num font-semibold text-slate-900" data-calc-line>₱' . $lCost . '</td>'
                    . '<td>' . $prioBadge . '</td></tr>';
            }
            $sectionsHtml[] = '<section class="rounded-lg border border-slate-200" data-id="' . $v->e($sId) . '" data-calc-section>'
                . '<header class="row-between flex-wrap gap-x-4 gap-y-1 border-b border-slate-200 bg-slate-50 px-4 py-3">'
                . '<div><h3 class="text-base font-semibold text-slate-900">' . $v->e($sName) . '</h3></div>'
                . '<p class="text-sm text-slate-700"><span data-calc-subcount>' . $subCnt . ' ' . ($subCnt === 1 ? 'item' : 'items') . '</span> · <span class="font-semibold tabular text-slate-900" data-calc-subtotal>₱' . $subTot . '</span></p></header>'
                . '<div class="scroll-thin overflow-x-auto"><table class="table min-w-[32rem]"><thead><tr><th><span class="sr-only">Include</span></th><th>Ingredient</th><th class="col-md">Already incoming</th><th class="num">Quantity</th><th class="num col-sm">Unit cost</th><th class="num">Est. cost</th><th>Priority</th></tr></thead><tbody>'
                . implode("\n", $rows) . '</tbody></table></div></section>';
        }

        $emptyBlock = '<p class="rounded-md border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-slate-600">No ingredients currently need replenishment.</p>';
        $html = (string) preg_replace('#(<section class="card min-w-0" aria-labelledby="list-title">.*?<div class="space-y-4 card-body">\s*<p class="text-sm text-slate-700">.*?</p>).*?(</div>\s*<footer)#s', '${1}' . "\n" . ($sectionsHtml !== [] ? implode("\n", $sectionsHtml) : $emptyBlock) . "\n" . '${2}', $html, 1);

        return (string) preg_replace(
            '#(<span data-calc-count>)\d+(</span> of \d+ items · <span[^>]*data-calc-total>)[^<]*(</span>)#s',
            '${1}' . $itemsToBuy . '</span> of ' . $itemsToBuy . ' items · <span class="font-semibold tabular text-slate-900" data-calc-total>₱' . ScmsMoneyQty::formatWholePesos($estCostTotalCents) . '${3}',
            $html,
            1,
        );
    }

    public function populateReceiving(string $html): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $receivable = $pdo->query("SELECT po.*, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id WHERE po.status IN ('sent', 'partial') ORDER BY po.expected_date ASC, po.po_id ASC")->fetchAll();

        $toRecCnt = count($receivable);
        $overdueCnt = 0;
        $dueTomorrowCnt = 0;
        foreach ($receivable as $po) {
            $exp = (string) ($po['expected_date'] ?? '');
            if ($exp !== '' && $exp < ScmsService::TODAY) {
                $overdueCnt++;
            } elseif ($exp === '2026-11-07') {
                $dueTomorrowCnt++;
            }
        }
        $recStats = $pdo->query("SELECT COALESCE(SUM(total_received), 0)::numeric(12,2) AS val, COUNT(*) AS cnt FROM purchase_order WHERE status IN ('received', 'partial') AND total_received > 0")->fetch();
        $recValCents = ScmsMoneyQty::dbMoneyToCents($recStats['val'] ?? '0');
        $recCnt = (int) ($recStats['cnt'] ?? 0);

        $html = (string) preg_replace('#(<p class="label-sm">To receive</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $toRecCnt . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Overdue</p>\s*<p class="kpi-value mt-1[^"]*">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $overdueCnt . '${2}' . ($overdueCnt === 0 ? 'None' : $overdueCnt . ' overdue') . '${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Due tomorrow</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $dueTomorrowCnt . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Received · last 4 weeks</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($recValCents) . '${2}' . $recCnt . ' ' . ($recCnt === 1 ? 'receipt' : 'receipts') . '${3}', $html, 1);

        $lineStmt = $pdo->prepare('SELECT pol.*, i.name AS ingredient_name, i.unit FROM purchase_order_line pol JOIN ingredient i ON i.ingredient_id = pol.ingredient_id WHERE pol.po_id = :id');
        $queueRows = [];
        foreach ($receivable as $po) {
            $poId = (string) $po['po_id'];
            $lineStmt->execute(['id' => $poId]);
            $stillParts = [];
            $remCents = 0;
            foreach ($lineStmt->fetchAll() as $ln) {
                $remMilli = max(0, ScmsMoneyQty::dbQtyToMilli($ln['quantity_ordered']) - ScmsMoneyQty::dbQtyToMilli($ln['quantity_received']));
                if ($remMilli > 0) {
                    $stillParts[] = $v->e(ScmsMoneyQty::formatQtyTrimmed($remMilli) . ' ' . $ln['unit'] . ' ' . $ln['ingredient_name']);
                    $remCents += ScmsMoneyQty::lineCostFromMilli($remMilli, ScmsMoneyQty::dbMoneyToCents($ln['unit_cost']));
                }
            }
            $expRaw = (string) ($po['expected_date'] ?? '');
            $expFmt = $expRaw !== '' ? date('M j', (int) strtotime($expRaw)) : '—';
            $badge = $this->shell->statusBadge('po', (string) $po['status']);
            $queueRows[] = '<tr data-id="' . $v->e($poId) . '">'
                . '<th scope="row"><a href="purchase-order-detail.html?id=' . $v->e($poId) . '" class="link">' . $v->e($poId) . '</a></th>'
                . '<td>' . $v->e($po['supplier_name']) . '</td>'
                . '<td class="whitespace-nowrap">' . $v->e($expFmt) . '</td>'
                . '<td>' . $badge . '</td>'
                . '<td class="col-md text-sm">' . implode('<br>', $stillParts) . '</td>'
                . '<td class="num col-sm whitespace-nowrap">₱' . ScmsMoneyQty::formatWholePesos($remCents) . '</td>'
                . '<td class="text-right"><a href="#receive-po-2026-0030" class="btn btn-secondary btn-sm">Receive</a></td></tr>';
        }

        $html = (string) preg_replace('#(<section class="card mt-6 min-w-0" aria-labelledby="queue-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . ($queueRows !== [] ? implode("\n", $queueRows) : '<tr><td colspan="7" class="py-6 text-center text-sm text-slate-600">No purchase orders waiting for delivery.</td></tr>') . "\n" . '${2}', $html, 1);

        if ($receivable === []) {
            $html = (string) preg_replace('#<form id="receive-po-2026-0030".*?</form>#s', '', $html, 1);
            $html = (string) preg_replace('#(<section[^>]*aria-labelledby="recent-title"[^>]*>.*?<tbody>).*?(</tbody>)#s', '${1}<tr><td colspan="6" class="py-6 text-center text-sm text-slate-600">No deliveries received yet.</td></tr>${2}', $html, 1);
        }

        return $html;
    }

    public function populateDemand(string $html): string
    {
        $v = $this->shell->view();
        $ings = $this->service->ingredientsWithStock();
        $totalIngs = count($ings);
        $listedRows = [];
        $allRows = [];

        foreach ($ings as $ing) {
            $id = (string) $ing['ingredient_id'];
            $name = (string) $ing['name'];
            $unit = (string) $ing['unit'];
            $usableMilli = (int) $ing['usable_milli'];
            $reorderMilli = ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']);
            $sk = (string) $ing['status_key'];
            $toBuyMilli = in_array($sk, ['out', 'critical', 'low'], true) ? ScmsMoneyQty::suggestedOrderQtyMilli($reorderMilli, $usableMilli) : 0;
            $estCostCents = ScmsMoneyQty::lineCostFromMilli($toBuyMilli, ScmsMoneyQty::dbMoneyToCents($ing['unit_cost']));
            $badgeHtml = $this->shell->statusBadge('stock_short', $sk);
            $rowClass = $sk === 'out' ? ' class="row-out"' : (in_array($sk, ['critical', 'low'], true) ? ' class="row-low"' : '');
            $tr = '<tr' . $rowClass . ' data-id="' . $v->e($id) . '">'
                . '<th scope="row">' . $v->e($name) . '</th>'
                . '<td class="num">0 ' . $v->e($unit) . '</td>'
                . '<td class="num text-slate-700">0 ' . $v->e($unit) . '</td>'
                . '<td class="num font-medium text-slate-900">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($usableMilli) . ' ' . $unit) . '</td>'
                . '<td class="num text-slate-700">0</td>'
                . '<td class="num text-slate-700">—</td>'
                . '<td class="num font-semibold text-slate-900">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($toBuyMilli) . ' ' . $unit) . ($toBuyMilli > 0 ? '<span class="cell-sub">₱' . ScmsMoneyQty::formatWholePesos($estCostCents) . '</span>' : '') . '</td>'
                . '<td>' . $badgeHtml . '</td></tr>';
            $allRows[] = $tr;
            if ($toBuyMilli > 0) {
                $listedRows[] = $tr;
            }
        }

        $listedCnt = count($listedRows);
        $html = (string) preg_replace('#(Create Purchase Order \()\d+(\))#', '${1}' . $listedCnt . '${2}', $html, 1);
        $html = (string) preg_replace('#(<button type="button"[^>]*data-tab-target="fc-listed">)[^<]*(</button>\s*<button type="button"[^>]*data-tab-target="fc-all">)[^<]*(</button>)#s', '${1}On the purchase list (' . $listedCnt . ')${2}All ingredients (' . $totalIngs . ')${3}', $html, 1);
        $html = (string) preg_replace('#(<div id="fc-listed"[^>]*>.*?<tbody>).*?(</tbody>.*?<p class="hint-3">)[^<]*(</p>)#s', '${1}' . "\n" . ($listedRows !== [] ? implode("\n", $listedRows) : '<tr><td colspan="8" class="py-6 text-center text-sm text-slate-600">No ingredients on the purchase list.</td></tr>') . "\n" . '${2}Showing ' . $listedCnt . ' of ' . $totalIngs . ' ingredients.${3}', $html, 1);

        return (string) preg_replace('#(<div id="fc-all"[^>]*>.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . ($allRows !== [] ? implode("\n", $allRows) : '<tr><td colspan="8" class="py-6 text-center text-sm text-slate-600">No ingredients added yet.</td></tr>') . "\n" . '${2}', $html, 1);
    }
}
