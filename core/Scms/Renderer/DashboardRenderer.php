<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Renders dashboard.html and the report-*.html pages using exact Decimal arithmetic.
 */
final class DashboardRenderer
{
    public function __construct(
        private readonly ScmsService $service,
        private readonly ShellAndSharedRenderer $shell,
    ) {
    }

    public function populateDashboard(string $html): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $todaySalesCents = ScmsMoneyQty::dbMoneyToCents(
            $pdo->query("SELECT COALESCE(SUM(total), 0)::numeric(12,2) FROM customer_order WHERE status = 'completed' AND order_date = '" . ScmsService::TODAY . "'")->fetchColumn(),
        );
        $todayOrders = (int) $pdo->query("SELECT COUNT(*) FROM customer_order WHERE status = 'completed' AND order_date = '" . ScmsService::TODAY . "'")->fetchColumn();
        $yesterdaySalesCents = ScmsMoneyQty::dbMoneyToCents(
            $pdo->query("SELECT COALESCE(SUM(total), 0)::numeric(12,2) FROM customer_order WHERE status = 'completed' AND order_date = '2026-11-05'")->fetchColumn(),
        );

        $html = (string) preg_replace(
            '#(<p class="text-sm font-medium text-slate-700">Today\'s Sales</p>.*?<p class="kpi-value mt-2">)[^<]*(</p>\s*<div class="kpi-sub mt-3">\s*<span[^>]*>)[^<]*(</span>\s*<span[^>]*>)[^<]*(</span>)#s',
            '${1}₱' . ScmsMoneyQty::formatWholePesos($todaySalesCents) . '${2}' . $todayOrders . ' ' . ($todayOrders === 1 ? 'order' : 'orders') . '${3}Yesterday ₱' . ScmsMoneyQty::formatWholePesos($yesterdaySalesCents) . '${4}',
            $html,
            1,
        );

        $ings = $this->service->ingredientsWithStock();
        $totalIngs = count($ings);
        $outCnt = 0;
        $belowCnt = 0;
        $nearCnt = 0;
        $nearLossCents = 0;
        $earliestNearText = 'No near-expiry batches';
        $attentionRows = [];
        $allRows = [];
        $nearListHtml = [];
        $suggestedHtml = [];
        $suggestedTotalCents = 0;
        $suggestedCnt = 0;

        foreach ($ings as $ing) {
            $id = (string) $ing['ingredient_id'];
            $name = (string) $ing['name'];
            $unit = (string) $ing['unit'];
            $usableMilli = (int) $ing['usable_milli'];
            $reorderMilli = ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']);
            $uCostCents = ScmsMoneyQty::dbMoneyToCents($ing['unit_cost']);
            $usable = ScmsMoneyQty::formatQtyTrimmed($usableMilli);
            $reorder = ScmsMoneyQty::formatQtyTrimmed($reorderMilli);
            $sk = (string) $ing['status_key'];
            $nearExp = $ing['nearest_expiry'] !== null ? date('M j', (int) strtotime((string) $ing['nearest_expiry'])) : '—';
            $rowClass = $sk === 'out' ? ' class="row-out"' : (in_array($sk, ['critical', 'low'], true) ? ' class="row-low"' : '');
            $badgeHtml = $this->shell->statusBadge('stock', $sk);

            $tr = '<tr' . $rowClass . ' data-id="' . $v->e($id) . '">'
                . '<th scope="row">' . $v->e($name) . '<span class="cell-sub sm:hidden">' . $v->e($unit) . '</span></th>'
                . '<td class="col-sm text-slate-700">' . $v->e($unit) . '</td>'
                . '<td class="num font-medium text-slate-900 stock-qty">' . $v->e($usable) . '<span class="cell-sub sm:hidden">reorder at ' . $v->e($reorder) . '</span></td>'
                . '<td class="num col-sm text-slate-700">' . $v->e($reorder) . '</td>'
                . '<td class="col-md text-slate-700">' . $v->e($nearExp) . '</td>'
                . '<td><span class="flex flex-wrap gap-1">' . $badgeHtml . '</span></td>'
                . '</tr>';

            $allRows[] = $tr;
            if (in_array($sk, ['out', 'critical', 'low', 'near'], true)) {
                $attentionRows[] = $tr;
            }

            if ($sk === 'out') {
                $outCnt++;
                $belowCnt++;
            } elseif (in_array($sk, ['critical', 'low'], true)) {
                $belowCnt++;
            } elseif ($sk === 'near') {
                $nearCnt++;
            }

            if (is_array($ing['near_batch'])) {
                $nb = $ing['near_batch'];
                $bQtyMilli = ScmsMoneyQty::dbQtyToMilli($nb['current_quantity'] ?? '0');
                $bCostCents = ScmsMoneyQty::lineCostFromMilli($bQtyMilli, $uCostCents);
                $nearLossCents += $bCostCents;
                $dl = (int) ($nb['days_left'] ?? 0);
                $dlText = $dl <= 0 ? 'Expires today' : ($dl === 1 ? 'Expires tomorrow' : "Expires in {$dl} days");
                $expFmt = date('M j', (int) strtotime((string) $nb['expiry_date']));
                if ($earliestNearText === 'No near-expiry batches') {
                    $earliestNearText = 'Earliest: ' . $name . ' (' . strtolower($dlText) . ')';
                }
                $nearListHtml[] = '<li class="flex items-start justify-between gap-3 py-3 first:pt-0" data-id="' . $v->e($id) . '">'
                    . '<div class="min-w-0"><p class="truncate font-medium text-slate-900">' . $v->e($name) . '</p>'
                    . '<p class="text-[13px] text-slate-600">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($bQtyMilli) . ' ' . $unit . ' · ' . $expFmt . ' · ₱' . ScmsMoneyQty::formatWholePesos($bCostCents)) . '</p></div>'
                    . '<span class="badge badge-amber">' . $v->e($dlText) . '</span></li>';
            }

            if (in_array($sk, ['out', 'critical', 'low'], true)) {
                $toBuyMilli = ScmsMoneyQty::suggestedOrderQtyMilli($reorderMilli, $usableMilli);
                $estCostCents = ScmsMoneyQty::lineCostFromMilli($toBuyMilli, $uCostCents);
                $suggestedTotalCents += $estCostCents;
                $suggestedCnt++;
                $supName = (string) ($ing['supplier_name'] ?: 'No preferred supplier');
                $suggestedHtml[] = '<li class="py-3 first:pt-0" data-id="' . $v->e($id) . '">'
                    . '<div class="flex items-start justify-between gap-3">'
                    . '<div class="min-w-0"><p class="flex flex-wrap items-center gap-2 font-medium text-slate-900">' . $v->e($name) . ' ' . $badgeHtml . '</p>'
                    . '<p class="text-[13px] text-slate-600">' . $v->e($supName) . '</p></div>'
                    . '<div class="shrink-0 text-right"><p class="tabular font-semibold text-slate-900">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($toBuyMilli) . ' ' . $unit) . '</p>'
                    . '<p class="tabular text-[13px] text-slate-600">₱' . ScmsMoneyQty::formatWholePesos($estCostCents) . '</p></div></div></li>';
            }
        }

        $atOrBelowOnly = max(0, $belowCnt - $outCnt);
        $html = (string) preg_replace(
            '#(<p class="text-sm font-medium text-slate-700">Low-Stock Ingredients</p>.*?<p class="kpi-value mt-2">)[^<]*(</p>\s*<div class="kpi-sub mt-3">\s*<span class="badge badge-out">.*?</svg>\s*)[^<]*(\s*</span>\s*<span class="badge badge-amber">.*?</svg>\s*)[^<]*(\s*</span>)#s',
            '${1}' . $belowCnt . '${2}' . $outCnt . ' out of stock${3}' . $atOrBelowOnly . ' below reorder level${4}',
            $html,
            1,
        );

        $pendingPos = $pdo->query(
            "SELECT po.*, s.name AS supplier_name FROM purchase_order po JOIN supplier s ON s.supplier_id = po.supplier_id WHERE po.status IN ('draft', 'sent', 'partial') ORDER BY po.po_id DESC",
        )->fetchAll();
        $poCnt = count($pendingPos);
        $poTotalCents = 0;
        $sentCnt = 0;
        $draftCnt = 0;
        $partialCnt = 0;
        $overdueCnt = 0;
        $pendingPoListHtml = [];
        foreach ($pendingPos as $po) {
            $st = (string) $po['status'];
            $totCents = ScmsMoneyQty::dbMoneyToCents($po['total_ordered']);
            $poTotalCents += $totCents;
            if ($st === 'sent') {
                $sentCnt++;
            } elseif ($st === 'draft') {
                $draftCnt++;
            } elseif ($st === 'partial') {
                $partialCnt++;
            }
            $exp = (string) ($po['expected_date'] ?? '');
            if ($exp !== '' && $exp < ScmsService::TODAY) {
                $overdueCnt++;
            }
            $stBadge = $this->shell->statusBadge('po', $st);
            $expLabel = $st === 'draft' ? 'Not sent yet' : ($exp !== '' ? 'Expected ' . date('M j', (int) strtotime($exp)) : 'Sent');
            $pendingPoListHtml[] = '<li class="py-3 first:pt-0" data-id="' . $v->e($po['po_id']) . '">'
                . '<a href="purchase-order-detail.html?id=' . $v->e($po['po_id']) . '" class="flex items-start justify-between gap-3 rounded hover:bg-slate-50">'
                . '<div class="min-w-0"><p class="font-medium text-slate-900">' . $v->e($po['po_id']) . '</p>'
                . '<p class="truncate text-[13px] text-slate-600">' . $v->e($po['supplier_name']) . '</p>'
                . '<p class="mt-1 text-[13px] text-slate-600">' . $v->e($expLabel) . '</p></div>'
                . '<div class="shrink-0 text-right">' . $stBadge . '<p class="tabular mt-1 strong-sm">₱' . ScmsMoneyQty::formatWholePesos($totCents) . '</p></div></a></li>';
        }

        $html = (string) preg_replace(
            '#(<p class="text-sm font-medium text-slate-700">Pending Purchase Orders</p>.*?<p class="kpi-value mt-2">)[^<]*(</p>\s*<div class="kpi-sub mt-3">\s*<span[^>]*>)[^<]*(</span>\s*<span class="badge badge-blue">.*?</svg>\s*)[^<]*(\s*</span>\s*<span class="badge badge-amber">.*?</svg>\s*)[^<]*(\s*</span>)#s',
            '${1}' . $poCnt . '${2}₱' . ScmsMoneyQty::formatWholePesos($poTotalCents) . ' total${3}' . $sentCnt . ' sent · ' . $draftCnt . ' draft · ' . $partialCnt . ' partial${4}' . $overdueCnt . ' overdue${5}',
            $html,
            1,
        );

        $html = (string) preg_replace(
            '#(<p class="text-sm font-medium text-slate-700">Near-Expiry Items</p>.*?<p class="kpi-value mt-2">)[^<]*(</p>\s*<div class="kpi-sub mt-3">\s*<span class="badge badge-amber">.*?</svg>\s*)[^<]*(\s*</span>\s*<span[^>]*>)[^<]*(</span>)#s',
            '${1}' . $nearCnt . '${2}₱' . ScmsMoneyQty::formatWholePesos($nearLossCents) . ' at risk${3}' . $v->e($earliestNearText) . '${4}',
            $html,
            1,
        );

        $attCnt = count($attentionRows);
        $html = (string) preg_replace(
            '#(<button type="button"[^>]*data-tab-target="inv-attention">)[^<]*(</button>\s*<button type="button"[^>]*data-tab-target="inv-all">)[^<]*(</button>)#s',
            '${1}Needs attention (' . $attCnt . ')${2}All (' . $totalIngs . ')${3}',
            $html,
            1,
        );
        $html = (string) preg_replace(
            '#(<div id="inv-attention"[^>]*>.*?<tbody>).*?(</tbody>.*?<p class="hint-3">)[^<]*(</p>)#s',
            '${1}' . "\n" . ($attentionRows !== [] ? implode("\n", $attentionRows) : '<tr><td colspan="6" class="py-6 text-center text-sm text-slate-600">No ingredients currently need attention.</td></tr>') . "\n" . '${2}Showing ' . $attCnt . ' of ' . $totalIngs . ' ingredients that need attention.${3}',
            $html,
            1,
        );
        $html = (string) preg_replace(
            '#(<div id="inv-all"[^>]*>.*?<tbody>).*?(</tbody>.*?<p class="hint-3">)[^<]*(</p>)#s',
            '${1}' . "\n" . ($allRows !== [] ? implode("\n", $allRows) : '<tr><td colspan="6" class="py-6 text-center text-sm text-slate-600">No ingredients added yet.</td></tr>') . "\n" . '${2}Showing ' . $totalIngs . ' of ' . $totalIngs . ' ingredients.${3}',
            $html,
            1,
        );

        $html = (string) preg_replace(
            '#(<section class="card flex min-w-0 flex-col" aria-labelledby="suggested-title">.*?<ul class="divide-y divide-slate-100">).*?(</ul>.*?<span class="text-slate-700">)[^<]*(</span>\s*<span class="tabular text-base font-semibold text-slate-900">)[^<]*(</span>.*?Create Purchase Order \()\d+(\))#s',
            '${1}' . "\n" . ($suggestedHtml !== [] ? implode("\n", $suggestedHtml) : '<li class="py-4 text-sm text-slate-600">No suggested purchases right now.</li>') . "\n" . '${2}' . $suggestedCnt . ' ' . ($suggestedCnt === 1 ? 'item' : 'items') . ' to order · estimated total${3}₱' . ScmsMoneyQty::formatWholePesos($suggestedTotalCents) . '${4}' . $suggestedCnt . '${5}',
            $html,
            1,
        );

        $html = (string) preg_replace(
            '#(<section class="card flex min-w-0 flex-col" aria-labelledby="pending-po-title">.*?<ul class="divide-y divide-slate-100">).*?(</ul>.*?<span class="text-slate-700">)[^<]*(</span>\s*<span class="tabular font-semibold text-slate-900">)[^<]*(</span>)#s',
            '${1}' . "\n" . ($pendingPoListHtml !== [] ? implode("\n", $pendingPoListHtml) : '<li class="py-4 text-sm text-slate-600">No pending purchase orders.</li>') . "\n" . '${2}' . $poCnt . ' pending${3}₱' . ScmsMoneyQty::formatWholePesos($poTotalCents) . '${4}',
            $html,
            1,
        );

        $wasteSummary = $pdo->query("SELECT COALESCE(ROUND(SUM(ABS(quantity) * COALESCE(unit_cost, 0)), 2), 0)::numeric(12,2) AS val, COUNT(*) AS cnt FROM inventory_transaction WHERE type = 'wastage'")->fetch();
        $wasteCents = ScmsMoneyQty::dbMoneyToCents($wasteSummary['val'] ?? '0');
        $wasteCnt = (int) ($wasteSummary['cnt'] ?? 0);
        $html = (string) preg_replace(
            '#(<section class="card flex min-w-0 flex-col" aria-labelledby="expiry-title">.*?<ul class="divide-y divide-slate-100">).*?(</ul>.*?Potential loss at risk\s*</span>\s*<span class="tabular font-semibold">)[^<]*(</span>.*?<span class="kpi-value !text-2xl !leading-8">)[^<]*(</span>\s*<span class="text-sm text-slate-600">)[^<]*(</span>\s*</p>\s*<ul class="mt-2 space-y-1 text-sm text-slate-700">).*?(</ul>)#s',
            '${1}' . "\n" . ($nearListHtml !== [] ? implode("\n", $nearListHtml) : '<li class="py-3 text-sm text-slate-600">No near-expiry batches.</li>') . "\n" . '${2}₱' . ScmsMoneyQty::formatWholePesos($nearLossCents) . '${3}₱' . ScmsMoneyQty::formatWholePesos($wasteCents) . '${4}' . $wasteCnt . ' ' . ($wasteCnt === 1 ? 'entry' : 'entries') . '${5}<li class="text-sm text-slate-600">No wastage recorded.</li>${6}',
            $html,
            1,
        );

        if ((int) $pdo->query('SELECT COUNT(*) FROM customer_order')->fetchColumn() === 0) {
            $html = (string) preg_replace('#(<ol class="divide-y divide-slate-100">).*?(</ol>)#s', '${1}<li class="py-3 text-sm text-slate-600">No dish sales recorded yet.</li>${2}', $html);
            $html = (string) preg_replace('#<p class="mt-4 flex items-start gap-2 rounded-md bg-red-50[^>]*>.*?</p>#s', '', $html);
        }

        $recCnt = (int) $pdo->query("SELECT COUNT(*) FROM purchase_order WHERE status IN ('received', 'partial') AND total_received > 0")->fetchColumn();
        if ($recCnt === 0) {
            $html = (string) preg_replace(
                '#(<section class="card flex min-w-0 flex-col" aria-labelledby="spending-title">.*?<span class="kpi-value">)[^<]*(</span>\s*<span class="text-sm text-slate-600">)[^<]*(</span>.*?<p class="mt-2 text-sm text-slate-700">).*?(</p>\s*<ul class="mt-3 divide-y divide-slate-100 border-t border-slate-200 text-sm">).*?(</ul>)#s',
                '${1}₱0${2}last 4 weeks · 0 receipts${3}Top supplier: <span class="font-semibold text-slate-900">—</span>${4}<li class="py-3 text-sm text-slate-600">No purchase receipts recorded yet.</li>${5}',
                $html,
                1,
            );
        }

        return $html;
    }

    public function populateReports(string $html, string $page): string
    {
        $pdo = $this->service->pdo();
        $hasData = ((int) $pdo->query('SELECT COUNT(*) FROM ingredient')->fetchColumn() > 0)
            || ((int) $pdo->query('SELECT COUNT(*) FROM customer_order')->fetchColumn() > 0)
            || ((int) $pdo->query('SELECT COUNT(*) FROM purchase_order')->fetchColumn() > 0);

        if (!$hasData && $page !== 'reports.html') {
            $html = (string) preg_replace(
                '#(<table class="table[^"]*">.*?<tbody>).*?(</tbody>)#s',
                '${1}<tr><td colspan="8" class="py-6 text-center text-sm text-slate-600">No records found for this report period.</td></tr>${2}',
                $html,
            );
        }

        return $html;
    }
}
