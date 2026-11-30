<?php

declare(strict_types=1);

/**
 * Shared topbar partial for Ace Bistro SCMS.
 *
 * @var string $startPage
 * @var string $businessName
 * @var string $userName
 * @var string $userInitials
 * @var string $roleLabel
 * @var string $csrfToken
 * @var array{low_count: int, near_count: int, po_count: int, low_items?: list<array<string, mixed>>, near_items?: list<array<string, mixed>>, po_items?: list<array<string, mixed>>} $alerts
 */
$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$lowCount = (int) ($alerts['low_count'] ?? 0);
$nearCount = (int) ($alerts['near_count'] ?? 0);
$poCount = (int) ($alerts['po_count'] ?? 0);
$lowItems = $alerts['low_items'] ?? [];
$nearItems = $alerts['near_items'] ?? [];
$poItems = $alerts['po_items'] ?? [];
$totalAdminAlerts = $lowCount + $nearCount + $poCount;
$totalKitchenAlerts = $lowCount + $nearCount;
$fmt = static fn (mixed $v): string => \Gfh\Core\Scms\Support\ScmsMoneyQty::formatQtyTrimmed(
    \Gfh\Core\Scms\Support\ScmsMoneyQty::dbQtyToMilli($v),
);
?>
      <header id="topbar" class="no-print app-topbar">
        <button type="button" data-drawer-open class="btn btn-ghost !px-2 lg:hidden" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false"><svg width="22" height="22" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/></svg></button>
        <a href="<?= $e($startPage) ?>" class="flex items-center gap-2 lg:hidden" aria-label="<?= $e($businessName) ?>, go to my start page">
          <span class="brand-mark-sm"><svg width="18" height="18" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M17 21a1 1 0 0 0 1-1v-5.35c0-.457.316-.844.727-1.041a4 4 0 0 0-2.134-7.589 5 5 0 0 0-9.186 0 4 4 0 0 0-2.134 7.588c.411.198.727.585.727 1.041V20a1 1 0 0 0 1 1Z"/><path d="M6 17h12"/></svg></span>
          <span class="hidden strong-sm xs:inline"><?= $e($businessName) ?></span>
        </a>
        <div class="ml-auto flex items-center gap-1 sm:gap-2">
          <div class="relative" data-roles="admin kitchen inventory procurement">
            <button type="button" data-dropdown-toggle="alerts-panel" class="btn btn-secondary relative !px-3" aria-haspopup="true" aria-expanded="false" aria-controls="alerts-panel">
              <svg width="18" height="18" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
              <span class="hidden sm:inline">Alerts</span>
              <span data-roles="admin inventory procurement" class="alert-count" aria-label="<?= $totalAdminAlerts ?> alerts"><?= $totalAdminAlerts ?></span>
              <span data-roles="kitchen" class="alert-count" aria-label="<?= $totalKitchenAlerts ?> alerts"><?= $totalKitchenAlerts ?></span>
            </button>
            <div id="alerts-panel" class="popover hidden absolute right-0 top-full z-30 mt-2 w-[min(92vw,380px)]" role="region" aria-label="Alerts">
              <div class="max-h-[70vh] divide-y divide-slate-100 overflow-y-auto">
                <p class="px-4 py-3 strong-sm">Needs attention</p>
                <div class="px-4 py-3">
                  <div class="row-between">
                    <h3 class="sec-title"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0 text-amber-700" aria-hidden="true" focusable="false"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>Low stock <span class="badge badge-amber"><?= $lowCount ?></span></h3>
                    <a href="inventory.html?status=below" class="link-sm">View all</a>
                  </div>
                  <?php if ($lowItems === []): ?>
                    <p class="mt-2 text-xs text-slate-600">No low-stock ingredients.</p>
                  <?php else: ?>
                    <ul class="mt-2 space-y-1">
                      <?php foreach (array_slice($lowItems, 0, 3) as $item): ?>
                        <?php $sk = (string) ($item['status_key'] ?? 'low'); ?>
                        <li><a href="inventory.html?status=<?= $e($sk) ?>" class="alert-row">
                          <span class="min-w-0">
                            <span class="cell-main"><?= $e((string) $item['name']) ?></span>
                            <span class="note-block"><?= $sk === 'out' ? 'Out of stock' : $e($fmt($item['usable_stock']) . ' ' . $item['unit'] . ' left · reorder at ' . $fmt($item['reorder_level'])) ?></span>
                          </span>
                          <?php if ($sk === 'out'): ?>
                            <span class="badge badge-out shrink-0">Out</span>
                          <?php elseif ($sk === 'critical'): ?>
                            <span class="badge badge-red shrink-0">Critical</span>
                          <?php else: ?>
                            <span class="badge badge-amber shrink-0">Low</span>
                          <?php endif; ?>
                        </a></li>
                      <?php endforeach; ?>
                    </ul>
                    <?php if (count($lowItems) > 3): ?>
                      <p class="hint">+ <?= count($lowItems) - 3 ?> more</p>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
                <div class="px-4 py-3">
                  <div class="row-between">
                    <h3 class="sec-title"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0 text-amber-700" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>Near expiry <span class="badge badge-amber"><?= $nearCount ?></span></h3>
                    <a href="inventory.html?status=near" class="link-sm">View all</a>
                  </div>
                  <?php if ($nearItems === []): ?>
                    <p class="mt-2 text-xs text-slate-600">No near-expiry batches.</p>
                  <?php else: ?>
                    <ul class="mt-2 space-y-1">
                      <?php foreach (array_slice($nearItems, 0, 3) as $item): ?>
                        <?php
                        $nb = $item['near_batch'] ?? null;
                        $dl = is_array($nb) ? (int) ($nb['days_left'] ?? 0) : 0;
                        $dlText = $dl <= 0 ? 'expires today' : ($dl === 1 ? 'expires tomorrow' : "expires in {$dl} days");
                        $bQty = is_array($nb) ? $fmt($nb['current_quantity'] ?? '0') : $fmt($item['usable_stock']);
                        ?>
                        <li><a href="inventory.html?status=near" class="alert-row">
                          <span class="min-w-0"><span class="cell-main"><?= $e((string) $item['name']) ?></span><span class="note-block"><?= $e($bQty . ' ' . $item['unit'] . ' · ' . $dlText) ?></span></span>
                          <span class="badge badge-amber shrink-0">Expiring</span>
                        </a></li>
                      <?php endforeach; ?>
                    </ul>
                    <?php if (count($nearItems) > 3): ?>
                      <p class="hint">+ <?= count($nearItems) - 3 ?> more</p>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
                <div class="px-4 py-3" data-roles="admin procurement">
                  <div class="row-between">
                    <h3 class="sec-title"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0 text-blue-700" aria-hidden="true" focusable="false"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>Pending purchase orders <span class="badge badge-blue"><?= $poCount ?></span></h3>
                    <a href="purchase-orders.html?status=pending" class="link-sm">View all</a>
                  </div>
                  <?php if ($poItems === []): ?>
                    <p class="mt-2 text-xs text-slate-600">No pending purchase orders.</p>
                  <?php else: ?>
                    <ul class="mt-2 space-y-1">
                      <?php foreach (array_slice($poItems, 0, 3) as $po): ?>
                        <?php
                        $st = (string) $po['status'];
                        $exp = (string) ($po['expected_date'] ?? '');
                        $note = $st === 'draft' ? 'Not sent yet' : ($exp !== '' ? 'Expected ' . date('M j', strtotime($exp)) : 'Sent');
                        ?>
                        <li><a href="purchase-orders.html?status=<?= $e($st) ?>" class="alert-row">
                          <span class="min-w-0"><span class="cell-main"><?= $e($po['po_id'] . ' · ' . $po['supplier_name']) ?></span><span class="note-block"><?= $e($note) ?></span></span>
                          <span class="badge <?= $st === 'draft' ? 'badge-slate' : ($st === 'partial' ? 'badge-amber' : 'badge-blue') ?> shrink-0"><?= $e(ucfirst($st)) ?></span>
                        </a></li>
                      <?php endforeach; ?>
                    </ul>
                    <?php if (count($poItems) > 3): ?>
                      <p class="hint">+ <?= count($poItems) - 3 ?> more</p>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
                <div class="px-4 py-3" data-roles="inventory">
                  <div class="row-between">
                    <h3 class="sec-title"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0 text-blue-700" aria-hidden="true" focusable="false"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>Pending deliveries <span class="badge badge-blue"><?= $poCount ?></span></h3>
                    <a href="receiving.html" class="link-sm">View all</a>
                  </div>
                  <?php if ($poItems === []): ?>
                    <p class="mt-2 text-xs text-slate-600">No pending deliveries.</p>
                  <?php else: ?>
                    <ul class="mt-2 space-y-1">
                      <?php foreach (array_slice($poItems, 0, 3) as $po): ?>
                        <?php
                        $st = (string) $po['status'];
                        $exp = (string) ($po['expected_date'] ?? '');
                        $note = $st === 'draft' ? 'Not sent yet' : ($exp !== '' ? 'Expected ' . date('M j', strtotime($exp)) : 'Sent');
                        ?>
                        <li><a href="receiving.html" class="alert-row">
                          <span class="min-w-0"><span class="cell-main"><?= $e($po['po_id'] . ' · ' . $po['supplier_name']) ?></span><span class="note-block"><?= $e($note) ?></span></span>
                          <span class="badge <?= $st === 'draft' ? 'badge-slate' : ($st === 'partial' ? 'badge-amber' : 'badge-blue') ?> shrink-0"><?= $e(ucfirst($st)) ?></span>
                        </a></li>
                      <?php endforeach; ?>
                    </ul>
                    <?php if (count($poItems) > 3): ?>
                      <p class="hint">+ <?= count($poItems) - 3 ?> more</p>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
          <div class="relative">
            <button type="button" data-dropdown-toggle="user-menu" class="flex min-h-[44px] min-w-[44px] items-center justify-center gap-1 rounded-full" aria-haspopup="true" aria-expanded="false" aria-controls="user-menu">
              <span class="sr-only">Account menu</span>
              <span class="user-chip">
                <span class="avatar" aria-hidden="true"><?= $e($userInitials) ?></span>
                <span class="hidden text-left leading-tight sm:block">
                  <span class="block text-[13px] font-semibold text-slate-900"><?= $e($userName) ?></span>
                  <span class="cell-xs"><?= $e($roleLabel) ?></span>
                </span>
              </span>
              <svg width="16" height="16" viewBox="0 0 24 24" class="i hidden shrink-0 text-slate-600 sm:block" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div id="user-menu" class="popover hidden absolute right-0 top-full z-30 mt-2 w-60" role="region" aria-label="Account">
              <div class="border-b border-slate-100 px-4 py-3">
                <p class="strong-sm"><?= $e($userName) ?></p>
                <p class="text-[13px] text-slate-600"><?= $e($roleLabel) ?></p>
              </div>
              <ul class="p-1">
                <li><a href="profile.html" class="menu-item"><svg width="18" height="18" viewBox="0 0 24 24" class="i shrink-0 text-slate-600" aria-hidden="true" focusable="false"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>My account</a></li>
                <li><button type="button" data-dialog-open="logout-dialog" class="menu-item w-full text-left"><svg width="18" height="18" viewBox="0 0 24 24" class="i shrink-0 text-slate-600" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg>Log out</button></li>
              </ul>
            </div>
          </div>
        </div>
      </header>
      <dialog id="logout-dialog" class="modal" aria-labelledby="logout-title">
        <form method="post" action="/logout">
          <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
          <div class="modal-head"><h2 id="logout-title" class="title-lg">Log out of <?= $e($businessName) ?>?</h2></div>
          <div class="modal-body"><p class="text-sm text-slate-700">You will need to log in again to continue.</p></div>
          <div class="modal-foot">
            <button type="button" data-dialog-close autofocus class="btn btn-secondary">Cancel</button>
            <button type="submit" data-loading-text="Logging out…" class="btn btn-primary">Log out</button>
          </div>
        </form>
      </dialog>
