<?php

declare(strict_types=1);

namespace Gfh\Core\Scms\Renderer;

use Gfh\Core\Http\Request;
use Gfh\Core\Scms\ScmsService;
use Gfh\Core\Scms\Support\ScmsMoneyQty;

/**
 * Renders inventory.html, inventory-item.html, ingredient-edit.html, and stock-movements.html.
 */
final class InventoryRenderer
{
    public function __construct(
        private readonly ScmsService $service,
        private readonly ShellAndSharedRenderer $shell,
    ) {
    }

    public function populateInventory(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $all = $this->service->ingredientsWithStock();

        $q = trim((string) ($request->query()['q'] ?? ''));
        $statusFilter = trim((string) ($request->query()['status'] ?? 'all'));
        if ($statusFilter === '') {
            $statusFilter = 'all';
        }
        $perPage = (int) ($request->query()['per_page'] ?? 20);
        if (!in_array($perPage, [20, 50, 100], true)) {
            $perPage = 20;
        }
        $page = max(1, (int) ($request->query()['page'] ?? 1));

        $counts = ['all' => count($all), 'attention' => 0, 'below' => 0, 'out' => 0, 'critical' => 0, 'low' => 0, 'near' => 0, 'ok' => 0];
        foreach ($all as $ing) {
            $sk = (string) $ing['status_key'];
            $counts[$sk] = ($counts[$sk] ?? 0) + 1;
            if (in_array($sk, ['out', 'critical', 'low'], true)) {
                $counts['below']++;
                $counts['attention']++;
            } elseif ($sk === 'near') {
                $counts['attention']++;
            }
        }

        $btnLabels = ['all' => 'All', 'attention' => 'Needs attention', 'below' => 'Below reorder level', 'out' => 'Out of stock', 'critical' => 'Critical', 'low' => 'Low stock', 'near' => 'Near-expiry', 'ok' => 'OK'];
        foreach ($btnLabels as $sKey => $sLabel) {
            $pressed = $statusFilter === $sKey ? 'true' : 'false';
            $cnt = $counts[$sKey] ?? 0;
            $html = (string) preg_replace(
                '#<button type="submit" form="filter-stock" name="status" value="' . $sKey . '" aria-pressed="[^"]*">[^<]*</button>#',
                '<button type="submit" form="filter-stock" name="status" value="' . $sKey . '" aria-pressed="' . $pressed . '">' . $sLabel . ' (' . $cnt . ')</button>',
                $html,
                1,
            );
        }

        $atOrBelow = $counts['critical'] + $counts['low'];
        $html = (string) preg_replace(
            '#(<p class="label-sm">Low or out of stock</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s',
            '${1}' . $counts['below'] . '${2}' . $counts['out'] . ' out of stock, ' . $atOrBelow . ' at or below reorder level${3}',
            $html,
            1,
        );

        $nearBatchesHtml = [];
        $nearLossCents = 0;
        foreach ($all as $ing) {
            if (is_array($ing['near_batch'])) {
                $nb = $ing['near_batch'];
                $bQtyMilli = ScmsMoneyQty::dbQtyToMilli($nb['current_quantity'] ?? '0');
                $bCostCents = ScmsMoneyQty::lineCostFromMilli($bQtyMilli, ScmsMoneyQty::dbMoneyToCents($ing['unit_cost']));
                $nearLossCents += $bCostCents;
                $dl = (int) ($nb['days_left'] ?? 0);
                $dlText = $dl <= 0 ? 'Expires today' : ($dl === 1 ? 'Expires tomorrow' : "Expires in {$dl} days");
                $expFmt = date('M j', (int) strtotime((string) $nb['expiry_date']));
                $nearBatchesHtml[] = '<li class="flex items-start justify-between gap-3 py-3 first:pt-0" data-id="' . $v->e($ing['ingredient_id']) . '">'
                    . '<div class="min-w-0"><p class="truncate font-medium text-slate-900">' . $v->e($ing['name']) . '</p>'
                    . '<p class="text-[13px] text-slate-600">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($bQtyMilli) . ' ' . $ing['unit'] . ' · ' . $expFmt . ' · ₱' . ScmsMoneyQty::formatWholePesos($bCostCents) . ' · batch ' . $nb['batch_id']) . '</p></div>'
                    . '<span class="badge badge-amber">' . $v->e($dlText) . '</span></li>';
            }
        }
        $html = (string) preg_replace('#(<p class="label-sm">Near expiry</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $counts['near'] . '${2}₱' . ScmsMoneyQty::formatWholePesos($nearLossCents) . ' potential loss at risk${3}', $html, 1);
        $html = (string) preg_replace('#(<section class="card flex min-w-0 flex-col" aria-labelledby="expiry-title">.*?<ul class="divide-y divide-slate-100">).*?(</ul>)#s', '${1}' . "\n" . ($nearBatchesHtml !== [] ? implode("\n", $nearBatchesHtml) : '<li class="py-3 text-sm text-slate-600">No near-expiry batches.</li>') . "\n" . '${2}', $html, 1);
        $html = (string) preg_replace('#(Potential loss at risk\s*</span>\s*<span class="tabular font-semibold">)[^<]*(</span>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($nearLossCents) . '${2}', $html, 1);

        $pdo = $this->service->pdo();
        $wasteRows = $pdo->query(
            "SELECT t.*, i.name AS ingredient_name, i.unit AS ingredient_unit, i.unit_cost AS current_unit_cost, u.name AS user_name
             FROM inventory_transaction t
             JOIN ingredient i ON i.ingredient_id = t.ingredient_id
             LEFT JOIN user_account u ON u.user_id = t.user_id
             WHERE t.type = 'wastage'
             ORDER BY t.occurred_at DESC, t.transaction_id DESC",
        )->fetchAll();

        $wasteTotalCents = 0;
        $wasteLogHtml = [];
        $byReason = [
            'Spoilage' => ['cnt' => 0, 'cents' => 0],
            'Expired' => ['cnt' => 0, 'cents' => 0],
            'Preparation waste' => ['cnt' => 0, 'cents' => 0],
            'Damaged' => ['cnt' => 0, 'cents' => 0],
        ];
        $byIng = [];
        foreach ($wasteRows as $w) {
            $qtyMilli = abs(ScmsMoneyQty::dbQtyToMilli($w['quantity']));
            $uCostCents = $w['unit_cost'] !== null ? ScmsMoneyQty::dbMoneyToCents($w['unit_cost']) : ScmsMoneyQty::dbMoneyToCents($w['current_unit_cost']);
            $costCents = ScmsMoneyQty::lineCostFromMilli($qtyMilli, $uCostCents);
            $wasteTotalCents += $costCents;
            $rsn = (string) $w['reason'];
            if (!isset($byReason[$rsn])) {
                $byReason[$rsn] = ['cnt' => 0, 'cents' => 0];
            }
            $byReason[$rsn]['cnt']++;
            $byReason[$rsn]['cents'] += $costCents;

            $iId = (string) $w['ingredient_id'];
            if (!isset($byIng[$iId])) {
                $byIng[$iId] = ['id' => $iId, 'name' => (string) $w['ingredient_name'], 'unit' => (string) $w['ingredient_unit'], 'milli' => 0, 'cents' => 0];
            }
            $byIng[$iId]['milli'] += $qtyMilli;
            $byIng[$iId]['cents'] += $costCents;

            $dtFmt = date('M j', (int) strtotime((string) $w['occurred_at']));
            $byUser = (string) ($w['user_name'] ?: ($w['user_id'] ?: 'Staff'));
            $wasteLogHtml[] = '<tr data-id="' . $v->e($w['transaction_id']) . '">'
                . '<td class="whitespace-nowrap">' . $v->e($dtFmt) . '</td>'
                . '<th scope="row"><a href="inventory-item.html?id=' . $v->e($iId) . '" class="link">' . $v->e($w['ingredient_name']) . '</a></th>'
                . '<td class="num">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($qtyMilli) . ' ' . $w['ingredient_unit']) . '</td>'
                . '<td>' . $v->e($rsn) . '</td>'
                . '<td class="num">₱' . ScmsMoneyQty::formatPesosWithCents($costCents) . '</td>'
                . '<td class="col-sm">' . $v->e($byUser) . '</td>'
                . '</tr>';
        }
        $wasteCnt = count($wasteRows);
        $html = (string) preg_replace('#(<p class="label-sm">Wastage · last 30 days</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($wasteTotalCents) . '${2}' . $wasteCnt . ' ' . ($wasteCnt === 1 ? 'entry' : 'entries') . '${3}', $html, 1);
        $html = (string) preg_replace('#(<section class="card flex min-w-0 flex-col" aria-labelledby="waste-title">.*?<span class="kpi-value">)[^<]*(</span>\s*<span class="text-sm text-slate-600">)[^<]*(</span>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($wasteTotalCents) . '${2}' . $wasteCnt . ' ' . ($wasteCnt === 1 ? 'entry' : 'entries') . '${3}', $html, 1);
        foreach ($byReason as $rName => $rData) {
            $html = (string) preg_replace(
                '#(<li class="flex justify-between gap-3 py-1\.5" data-reason="' . preg_quote($rName, '#') . '">\s*<span>[^<]*</span>\s*<span class="tabular shrink-0">)[^<]*(</span>)#s',
                '${1}' . $rData['cnt'] . ' ' . ($rData['cnt'] === 1 ? 'entry' : 'entries') . ' · ₱' . ScmsMoneyQty::formatPesosWithCents($rData['cents']) . '${2}',
                $html,
                1,
            );
        }
        usort($byIng, static fn (array $a, array $b): int => $b['cents'] <=> $a['cents']);
        $topWasteIngHtml = [];
        foreach (array_slice($byIng, 0, 3) as $bi) {
            $topWasteIngHtml[] = '<li class="flex justify-between gap-3" data-id="' . $v->e($bi['id']) . '"><span class="truncate">' . $v->e($bi['name']) . '</span><span class="tabular shrink-0">' . $v->e(ScmsMoneyQty::formatQtyTrimmed($bi['milli']) . ' ' . $bi['unit']) . ' · ₱' . ScmsMoneyQty::formatWholePesos($bi['cents']) . '</span></li>';
        }
        $html = (string) preg_replace('#(<h3 class="mt-3 strong-sm">Largest by cost</h3>\s*<ul class="page-lead space-y-1">).*?(</ul>)#s', '${1}' . "\n" . ($topWasteIngHtml !== [] ? implode("\n", $topWasteIngHtml) : '<li class="text-sm text-slate-600">No wastage recorded.</li>') . "\n" . '${2}', $html, 1);
        $html = (string) preg_replace('#(<section class="card mt-4 min-w-0 md:mt-6" aria-labelledby="waste-log-title">.*?<tbody>).*?(</tbody>\s*<tfoot>\s*<tr>\s*<th[^>]*>)[^<]*(</th>\s*<td[^>]*>)[^<]*(</td>)#s', '${1}' . "\n" . implode("\n", $wasteLogHtml) . "\n" . '${2}Total · ' . $wasteCnt . ' ' . ($wasteCnt === 1 ? 'entry' : 'entries') . '${3}₱' . ScmsMoneyQty::formatPesosWithCents($wasteTotalCents) . '${4}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Ingredients</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>\s*<p class="page-lead">)[^<]*(</p>)#s', '${1}' . $counts['all'] . '${2}' . $counts['ok'] . ' in good shape${3}', $html, 1);

        $filtered = array_values(array_filter($all, static function (array $ing) use ($q, $statusFilter): bool {
            $sk = (string) $ing['status_key'];
            $matchStatus = match ($statusFilter) {
                'all' => true,
                'attention' => in_array($sk, ['out', 'critical', 'low', 'near'], true),
                'below' => in_array($sk, ['out', 'critical', 'low'], true),
                default => $sk === $statusFilter,
            };
            if (!$matchStatus) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($ing['name'] . ' ' . $ing['category']);
                if (!str_contains($hay, mb_strtolower($q))) {
                    return false;
                }
            }
            return true;
        }));

        $totalFiltered = count($filtered);
        $offset = ($page - 1) * $perPage;
        $pageRows = array_slice($filtered, $offset, $perPage);

        $rowsHtml = [];
        foreach ($pageRows as $ing) {
            $id = (string) $ing['ingredient_id'];
            $name = (string) $ing['name'];
            $cat = (string) $ing['category'];
            $unit = (string) $ing['unit'];
            $usable = ScmsMoneyQty::formatQtyTrimmed((int) $ing['usable_milli']);
            $reorder = ScmsMoneyQty::formatQtyTrimmed(ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']));
            $sk = (string) $ing['status_key'];
            $rowClass = $sk === 'out' ? ' class="row-out"' : (in_array($sk, ['critical', 'low'], true) ? ' class="row-low"' : '');
            $barColor = match ($sk) {
                'out' => 'bg-red-900',
                'critical' => 'bg-red-600',
                'low' => 'bg-amber-700',
                default => $ing['well_stocked'] ? 'bg-green-700' : 'bg-slate-400',
            };
            $barPct = (string) $ing['bar_pct'];

            $nearExp = $ing['nearest_expiry'] !== null ? date('M j', (int) strtotime((string) $ing['nearest_expiry'])) : '—';
            $incCell = '—';
            if (is_array($ing['incoming'])) {
                $incQty = ScmsMoneyQty::formatQtyTrimmed(ScmsMoneyQty::dbQtyToMilli($ing['incoming']['incoming_qty']));
                $incPo = (string) $ing['incoming']['po_id'];
                $incCell = $v->e($incQty . ' ' . $unit) . ' · <a href="purchase-order-detail.html?id=' . $v->e($incPo) . '" class="link">' . $v->e($incPo) . '</a>';
            }

            $badgeHtml = $this->shell->statusBadge('stock', $sk);

            $rowsHtml[] = '<tr' . $rowClass . ' data-id="' . $v->e($id) . '">'
                . '<th scope="row"><a href="inventory-item.html?id=' . $v->e($id) . '" class="link">' . $v->e($name) . '</a><span class="cell-sub">' . $v->e($cat) . '</span></th>'
                . '<td class="col-sm text-slate-700">' . $v->e($unit) . '</td>'
                . '<td class="num"><span class="font-medium text-slate-900 stock-qty">' . $v->e($usable) . '</span>'
                . '<span class="relative mt-1.5 block h-2 w-28 rounded-full bg-slate-200 ml-auto" role="img" aria-label="' . $v->e($usable . ' ' . $unit) . ' in stock">'
                . '<span class="absolute inset-y-0 left-0 rounded-full ' . $barColor . '" style="width:' . $v->e($barPct) . '%"></span>'
                . '<span class="stock-tick absolute -inset-y-1 w-0.5 rounded bg-slate-900 ring-1 ring-white" style="left:50%"></span></span></td>'
                . '<td class="num col-sm text-slate-700">' . $v->e($reorder) . '</td>'
                . '<td class="col-md text-slate-700">' . $v->e($nearExp) . '</td>'
                . '<td class="col-xl text-slate-700">' . $incCell . '</td>'
                . '<td><span class="flex flex-wrap gap-1">' . $badgeHtml . '</span></td>'
                . '</tr>';
        }

        $html = (string) preg_replace('#(<section class="card mt-4 min-w-0 md:mt-6" aria-labelledby="stock-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}', $html, 1);

        $fromNum = $totalFiltered === 0 ? 0 : $offset + 1;
        $toNum = min($totalFiltered, $offset + count($pageRows));

        return (string) preg_replace(
            '#Showing <strong>[^<]*</strong> of <strong>[^<]*</strong> ingredients#',
            'Showing <strong>' . $fromNum . '–' . $toNum . '</strong> of <strong>' . $totalFiltered . '</strong> ingredients',
            $html,
            1,
        );
    }

    public function populateInventoryItem(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();
        $ingId = trim((string) ($request->query()['id'] ?? ''));

        $target = null;
        foreach ($this->service->ingredientsWithStock(true) as $ing) {
            if ($ingId === '' || $ing['ingredient_id'] === $ingId) {
                $target = $ing;
                break;
            }
        }

        if ($target === null) {
            $html = (string) preg_replace('#<h1 class="page-title">[^<]*</h1>#', '<h1 class="page-title">No ingredient selected</h1>', $html, 1);
            return (string) preg_replace('#(<tbody>).*?(</tbody>)#s', '${1}<tr><td colspan="6" class="py-4 text-center text-sm text-slate-600">No records found.</td></tr>${2}', $html);
        }

        $id = (string) $target['ingredient_id'];
        $name = (string) $target['name'];
        $unit = (string) $target['unit'];
        $usable = ScmsMoneyQty::formatQtyTrimmed((int) $target['usable_milli']);
        $reorder = ScmsMoneyQty::formatQtyTrimmed(ScmsMoneyQty::dbQtyToMilli($target['reorder_level']));

        $html = str_replace('ING-06', $v->e($id), $html);
        $html = (string) preg_replace('#<h1 class="page-title">[^<]*</h1>#', '<h1 class="page-title">' . $v->e($name) . '</h1>', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Usable stock</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $v->e($usable . ' ' . $unit) . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Reorder level</p>\s*<p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $v->e($reorder . ' ' . $unit) . '${2}', $html, 1);

        $batchesHtml = [];
        foreach ($target['batches'] as $b) {
            $bId = (string) $b['batch_id'];
            $bQty = ScmsMoneyQty::formatQtyTrimmed(ScmsMoneyQty::dbQtyToMilli($b['current_quantity']));
            $bCost = ScmsMoneyQty::formatPesosWithCents(ScmsMoneyQty::dbMoneyToCents($b['unit_cost']));
            $recOn = date('M j, Y', (int) strtotime((string) $b['received_on']));
            $expOn = date('M j, Y', (int) strtotime((string) $b['expiry_date']));
            $batchesHtml[] = '<tr data-id="' . $v->e($bId) . '"><th scope="row">' . $v->e($bId) . '</th><td>' . $v->e($recOn) . '</td><td>' . $v->e($expOn) . '</td><td class="num">' . $v->e($bQty . ' ' . $unit) . '</td><td class="num">₱' . $v->e($bCost) . '</td><td><span class="badge badge-slate">Usable</span></td></tr>';
        }
        $html = (string) preg_replace('#(<section[^>]*aria-labelledby="batches-title"[^>]*>.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . ($batchesHtml !== [] ? implode("\n", $batchesHtml) : '<tr><td colspan="6" class="py-4 text-center text-sm text-slate-600">No active batches in stock.</td></tr>') . "\n" . '${2}', $html, 1);

        $txStmt = $pdo->prepare('SELECT t.*, u.name AS user_name FROM inventory_transaction t LEFT JOIN user_account u ON u.user_id = t.user_id WHERE t.ingredient_id = :id ORDER BY t.transaction_id DESC LIMIT 20');
        $txStmt->execute(['id' => $id]);
        $txRows = [];
        foreach ($txStmt->fetchAll() as $t) {
            $dtFmt = date('M j, g:i A', (int) strtotime((string) $t['occurred_at']));
            $qtyMilli = ScmsMoneyQty::dbQtyToMilli($t['quantity']);
            $qtyStr = ($qtyMilli >= 0 ? '+' : '−') . ScmsMoneyQty::formatQtyTrimmed(abs($qtyMilli)) . ' ' . $unit;
            $by = $t['user_id'] === null ? 'System' : (string) ($t['user_name'] ?: $t['user_id']);
            $txRows[] = '<tr><td>' . $v->e($dtFmt) . '</td><td><span class="badge badge-slate">' . $v->e($t['type']) . '</span></td><td class="num">' . $v->e($qtyStr) . '</td><td>' . $v->e($t['reason']) . '</td><td>' . $v->e($by) . '</td></tr>';
        }

        return (string) preg_replace('#(<section[^>]*aria-labelledby="history-title"[^>]*>.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . ($txRows !== [] ? implode("\n", $txRows) : '<tr><td colspan="5" class="py-4 text-center text-sm text-slate-600">No stock movements recorded for this ingredient.</td></tr>') . "\n" . '${2}', $html, 1);
    }

    public function populateIngredientEdit(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $ingId = trim((string) ($request->query()['id'] ?? 'ING-06'));
        $stmt = $this->service->pdo()->prepare('SELECT * FROM ingredient WHERE ingredient_id = :id');
        $stmt->execute(['id' => $ingId]);
        $ing = $stmt->fetch();
        if (!is_array($ing)) {
            return $html;
        }

        $name = $v->e($ing['name']);
        $id = $v->e($ing['ingredient_id']);
        $reorder = ScmsMoneyQty::formatQtyTrimmed(ScmsMoneyQty::dbQtyToMilli($ing['reorder_level']));
        $html = str_replace('value="ING-06"', 'value="' . $id . '"', $html);
        $html = str_replace('inventory-item.html?id=ING-06', 'inventory-item.html?id=' . $id, $html);
        $html = str_replace('<h1 class="page-title">Edit Eggs</h1>', '<h1 class="page-title">Edit ' . $name . '</h1>', $html);
        $html = (string) preg_replace('#(<input id="name"[^>]*\bvalue=")[^"]*(")#', '${1}' . $name . '${2}', $html, 1);
        $html = (string) preg_replace('#(<input id="reorder_level"[^>]*\bvalue=")[^"]*(")#', '${1}' . $v->e($reorder) . '${2}', $html, 1);

        return (string) preg_replace('#(<input id="near_expiry_days"[^>]*\bvalue=")[^"]*(")#', '${1}' . (int) $ing['near_expiry_days'] . '${2}', $html, 1);
    }

    public function populateStockMovements(string $html, Request $request): string
    {
        $v = $this->shell->view();
        $pdo = $this->service->pdo();

        $typeFilter = trim((string) ($request->query()['type'] ?? ''));
        $ingFilter = trim((string) ($request->query()['ingredient_id'] ?? ''));
        $userFilter = trim((string) ($request->query()['user_id'] ?? ''));

        $txns = $pdo->query(
            'SELECT t.*, i.name AS ingredient_name, i.unit AS ingredient_unit, u.name AS user_name
             FROM inventory_transaction t
             JOIN ingredient i ON i.ingredient_id = t.ingredient_id
             LEFT JOIN user_account u ON u.user_id = t.user_id
             ORDER BY t.transaction_id DESC',
        )->fetchAll();

        $mvCnt = 0;
        $inCnt = 0;
        $inValCents = 0;
        $wasteCnt = 0;
        $wasteValCents = 0;
        $adjCnt = 0;
        foreach ($txns as $t) {
            if ($ingFilter !== '' && $t['ingredient_id'] !== $ingFilter) {
                continue;
            }
            if ($userFilter !== '') {
                if ($userFilter === 'system' && $t['user_id'] !== null) {
                    continue;
                }
                if ($userFilter !== 'system' && $t['user_id'] !== $userFilter) {
                    continue;
                }
            }
            $mvCnt++;
            $tp = (string) $t['type'];
            $qMilli = abs(ScmsMoneyQty::dbQtyToMilli($t['quantity']));
            $uCostCents = ScmsMoneyQty::dbMoneyToCents($t['unit_cost']);
            if ($tp === 'stock_in') {
                $inCnt++;
                $inValCents += ScmsMoneyQty::lineCostFromMilli($qMilli, $uCostCents);
            } elseif ($tp === 'wastage') {
                $wasteCnt++;
                $wasteValCents += ScmsMoneyQty::lineCostFromMilli($qMilli, $uCostCents);
            } elseif (in_array($tp, ['adjustment', 'count'], true)) {
                $adjCnt++;
            }
        }

        $html = (string) preg_replace('#(<p class="label-sm">Movements</p><p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $mvCnt . '${2}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Stock in</p><p class="kpi-value mt-1">)[^<]*(</p><p class="text-sm text-slate-700">)[^<]*(</p>)#s', '${1}' . $inCnt . '${2}₱' . ScmsMoneyQty::formatWholePesos($inValCents) . ' received${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Wastage</p><p class="kpi-value mt-1">)[^<]*(</p><p class="text-sm text-slate-700">)[^<]*(</p>)#s', '${1}₱' . ScmsMoneyQty::formatWholePesos($wasteValCents) . '${2}' . $wasteCnt . ' ' . ($wasteCnt === 1 ? 'entry' : 'entries') . '${3}', $html, 1);
        $html = (string) preg_replace('#(<p class="label-sm">Adjustments and counts</p><p class="kpi-value mt-1">)[^<]*(</p>)#s', '${1}' . $adjCnt . '${2}', $html, 1);

        $filtered = array_values(array_filter($txns, static function (array $t) use ($typeFilter, $ingFilter, $userFilter): bool {
            if ($typeFilter !== '' && $t['type'] !== $typeFilter) {
                return false;
            }
            if ($ingFilter !== '' && $t['ingredient_id'] !== $ingFilter) {
                return false;
            }
            if ($userFilter !== '') {
                if ($userFilter === 'system' && $t['user_id'] !== null) {
                    return false;
                }
                if ($userFilter !== 'system' && $t['user_id'] !== $userFilter) {
                    return false;
                }
            }
            return true;
        }));

        $rowsHtml = [];
        foreach (array_slice($filtered, 0, 20) as $t) {
            $dt = (int) strtotime((string) $t['occurred_at']);
            $dateCell = date('M j', $dt) . '<span class="cell-sub">' . date('g:i A', $dt) . '</span>';
            $ingId = (string) $t['ingredient_id'];
            $ingName = (string) $t['ingredient_name'];
            $unit = (string) $t['ingredient_unit'];
            $typeLabel = match ((string) $t['type']) {
                'stock_in' => 'Stock in',
                'wastage' => 'Wastage',
                'adjustment' => 'Adjustment',
                'count' => 'Count',
                default => 'Stock out',
            };
            $qtyMilli = ScmsMoneyQty::dbQtyToMilli($t['quantity']);
            $qtyStr = ($qtyMilli >= 0 ? '+' : '−') . ScmsMoneyQty::formatQtyTrimmed(abs($qtyMilli)) . ' ' . $unit;
            $valStr = '—';
            if (in_array((string) $t['type'], ['stock_in', 'wastage'], true) && $t['unit_cost'] !== null) {
                $lineCents = ScmsMoneyQty::lineCostFromMilli(abs($qtyMilli), ScmsMoneyQty::dbMoneyToCents($t['unit_cost']));
                $valStr = '₱' . ScmsMoneyQty::formatPesosWithCents($lineCents);
            }
            $reason = (string) $t['reason'];
            if ((string) $t['note'] !== '') {
                $reason .= ' · ' . (string) $t['note'];
            }
            $by = $t['user_id'] === null ? 'System' : (string) ($t['user_name'] ?: $t['user_id']);

            $rowsHtml[] = '<tr>'
                . '<td class="whitespace-nowrap">' . $dateCell . '</td>'
                . '<td><a href="inventory-item.html?id=' . $v->e($ingId) . '" class="link">' . $v->e($ingName) . '</a></td>'
                . '<td><span class="badge badge-slate">' . $v->e($typeLabel) . '</span></td>'
                . '<td class="num font-medium text-slate-900">' . $v->e($qtyStr) . '</td>'
                . '<td class="num">' . $v->e($valStr) . '</td>'
                . '<td>' . $v->e($reason) . '</td>'
                . '<td class="col-sm">' . $v->e($by) . '</td>'
                . '</tr>';
        }

        $html = (string) preg_replace('#(<section class="card mt-4 min-w-0 md:mt-6" aria-labelledby="mv-title">.*?<tbody>).*?(</tbody>)#s', '${1}' . "\n" . implode("\n", $rowsHtml) . "\n" . '${2}', $html, 1);
        $totalFiltered = count($filtered);
        $fromNum = $totalFiltered === 0 ? 0 : 1;
        $toNum = min($totalFiltered, count($rowsHtml));

        return (string) preg_replace(
            '#Showing <strong>[^<]*</strong> of <strong>[^<]*</strong> movements#',
            'Showing <strong>' . $fromNum . '–' . $toNum . '</strong> of <strong>' . $totalFiltered . '</strong> movements',
            $html,
            1,
        );
    }
}
