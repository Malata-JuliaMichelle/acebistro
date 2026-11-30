<?php

declare(strict_types=1);

/**
 * Shared flash slot partial for Ace Bistro SCMS.
 *
 * @var array{type?: string, text?: string}|null $flash
 */
$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$type = is_array($flash) ? ($flash['type'] ?? '') : '';
$text = is_array($flash) ? ($flash['text'] ?? '') : '';
?>
      <div id="flash-slot" class="no-print toast-stack" role="status" aria-live="polite">
        <div data-flash="success"<?= $type === 'success' ? '' : ' hidden' ?> class="toast toast-success">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 mt-0.5 text-brand" aria-hidden="true" focusable="false"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
          <div class="min-w-0 flex-1"><p class="font-semibold text-slate-900">Saved.</p><p class="mt-0.5 text-sm text-slate-600" data-flash-text><?= $type === 'success' ? $e($text) : '' ?></p></div>
          <button type="button" data-toast-close class="btn btn-ghost btn-sm -my-1 !min-h-[32px] !px-2" aria-label="Dismiss notification"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div data-flash="error"<?= $type === 'error' ? '' : ' hidden' ?> role="alert" class="toast toast-error">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 mt-0.5 text-red-700" aria-hidden="true" focusable="false"><polygon points="7.86 2 16.14 2 22 7.86 22 16.14 16.14 22 7.86 22 2 16.14 2 7.86 7.86 2"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
          <div class="min-w-0 flex-1"><p class="font-semibold text-slate-900">Could not save.</p><p class="mt-0.5 text-sm text-slate-600" data-flash-text><?= $type === 'error' ? $e($text) : '' ?></p></div>
          <button type="button" data-toast-close class="btn btn-ghost btn-sm -my-1 !min-h-[32px] !px-2" aria-label="Dismiss notification"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <div data-flash="warning"<?= $type === 'warning' ? '' : ' hidden' ?> class="toast toast-warning">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0 mt-0.5 text-amber-700" aria-hidden="true" focusable="false"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
          <div class="min-w-0 flex-1"><p class="font-semibold text-slate-900">Please check.</p><p class="mt-0.5 text-sm text-slate-600" data-flash-text><?= $type === 'warning' ? $e($text) : '' ?></p></div>
          <button type="button" data-toast-close class="btn btn-ghost btn-sm -my-1 !min-h-[32px] !px-2" aria-label="Dismiss notification"><svg width="16" height="16" viewBox="0 0 24 24" class="i shrink-0" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
      </div>
