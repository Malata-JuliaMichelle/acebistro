<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class CsrfAndValidationPostTest extends ScmsDatabaseTestCase
{
    /** @return list<array{path: string, invalidBody: array<string, mixed>}> */
    private static function allPostEndpoints(): array
    {
        return [
            ['path' => '/login', 'invalidBody' => ['username' => '', 'password' => '']],
            ['path' => '/logout', 'invalidBody' => []],
            ['path' => '/account', 'invalidBody' => ['name' => '']],
            ['path' => '/account/password', 'invalidBody' => ['current_password' => 'wrong', 'new_password' => 'short', 'confirm_password' => 'mismatch']],
            ['path' => '/users', 'invalidBody' => ['name' => '', 'username' => 'x', 'role' => 'invalid', 'password' => '123']],
            ['path' => '/users/update', 'invalidBody' => ['user_id' => 'USR-999', 'name' => '']],
            ['path' => '/users/status', 'invalidBody' => ['user_id' => 'USR-01', 'is_active' => '0']],
            ['path' => '/users/reset-password', 'invalidBody' => ['user_id' => 'USR-02', 'password' => 'short']],
            ['path' => '/users/delete', 'invalidBody' => ['user_id' => 'USR-01']],
            ['path' => '/ingredients', 'invalidBody' => ['name' => '', 'category' => '', 'unit' => '', 'reorder_level' => '-5']],
            ['path' => '/ingredients/update', 'invalidBody' => ['ingredient_id' => 'ING-01', 'name' => '', 'reorder_level' => '-1']],
            ['path' => '/ingredients/status', 'invalidBody' => ['ingredient_id' => 'ING-999']],
            ['path' => '/ingredients/archive', 'invalidBody' => ['ingredient_id' => 'ING-999']],
            ['path' => '/ingredients/reorder-level', 'invalidBody' => ['ingredient_id' => 'ING-01', 'reorder_level' => '-10']],
            ['path' => '/stock/in', 'invalidBody' => ['ingredient_id' => 'ING-01', 'quantity_received' => '-5', 'unit_cost' => '100', 'received_on' => '2026-11-10', 'expiry_date' => '2026-11-01']],
            ['path' => '/stock/out', 'invalidBody' => ['ingredient_id' => 'ING-01', 'quantity_used' => '0', 'reason' => '']],
            ['path' => '/stock/wastage', 'invalidBody' => ['ingredient_id' => 'ING-01', 'quantity_wasted' => '-1', 'reason' => '']],
            ['path' => '/stock/count', 'invalidBody' => ['ingredient_id' => 'ING-01', 'counted_quantity' => '-2', 'reason' => '']],
            ['path' => '/menu', 'invalidBody' => ['name' => '', 'category' => '', 'price' => '-50', 'prep_minutes' => '0']],
            ['path' => '/menu/update', 'invalidBody' => ['item_id' => 'MNU-999', 'name' => 'Valid', 'category' => 'Rice Meals', 'price' => '100', 'prep_minutes' => '10']],
            ['path' => '/menu/delete', 'invalidBody' => ['item_id' => 'MNU-999']],
            ['path' => '/suppliers', 'invalidBody' => ['name' => '', 'email' => 'not-an-email']],
            ['path' => '/suppliers/update', 'invalidBody' => ['supplier_id' => 'SUP-999', 'name' => 'Valid Supplier']],
            ['path' => '/suppliers/delete', 'invalidBody' => ['supplier_id' => 'SUP-999']],
            ['path' => '/purchase-orders', 'invalidBody' => ['order_date' => 'invalid-date']],
            ['path' => '/purchase-orders/cancel', 'invalidBody' => ['po_id' => 'PO-9999-9999']],
            ['path' => '/receiving', 'invalidBody' => ['po_id' => 'PO-9999-9999']],
            ['path' => '/settings/business', 'invalidBody' => ['business_name' => '', 'contact_number' => 'abc', 'address' => '']],
            ['path' => '/settings/inventory', 'invalidBody' => ['default_near_expiry_days' => '0', 'safety_stock_days' => '99', 'critical_threshold_pct' => '0', 'well_stocked_multiple' => '1']],
            ['path' => '/settings/payments', 'invalidBody' => ['payment_label' => ['PAY-1' => '']]],
            ['path' => '/settings/categories', 'invalidBody' => ['kind' => 'ingredient', 'name' => '']],
            ['path' => '/settings/categories/update', 'invalidBody' => ['category_id' => 'CAT-I1', 'name' => '']],
            ['path' => '/settings/categories/archive', 'invalidBody' => ['category_id' => 'CAT-NONE']],
            ['path' => '/settings/units', 'invalidBody' => ['name' => '']],
            ['path' => '/settings/units/update', 'invalidBody' => ['unit_id' => 'UNT-999', 'name' => 'Valid']],
            ['path' => '/orders', 'invalidBody' => ['item_id' => []]],
            ['path' => '/orders/cancel', 'invalidBody' => ['order_id' => 'ORD-99999']],
        ];
    }

    public function testEveryPostEndpointRejectsMissingOrInvalidCsrfWith403(): void
    {
        foreach (self::allPostEndpoints() as $endpoint) {
            $session = $this->makeSession('USR-01');
            $missingCsrf = $this->postForm($endpoint['path'], $endpoint['invalidBody'], $session, false);
            $this->assertSame(403, $missingCsrf->status(), "POST {$endpoint['path']} without CSRF must return 403");

            $wrongCsrf = $this->postForm($endpoint['path'], $endpoint['invalidBody'] + ['_csrf' => 'forged-token'], $session, false);
            $this->assertSame(403, $wrongCsrf->status(), "POST {$endpoint['path']} with forged CSRF must return 403");
        }
    }

    public function testEveryPostEndpointRejectsInvalidPayloadWithValidationFailure(): void
    {
        foreach (self::allPostEndpoints() as $endpoint) {
            $path = $endpoint['path'];
            if ($path === '/logout') {
                continue;
            }

            if ($path === '/login') {
                $anonSession = $this->makeSession(null);
                $res = $this->postForm('/login', $endpoint['invalidBody'], $anonSession, true);
                $this->assertSame(422, $res->status(), 'Invalid POST /login must return 422');
                continue;
            }

            $adminSession = $this->makeSession('USR-01');
            $res = $this->postForm($path, $endpoint['invalidBody'], $adminSession, true);
            $this->assertSame(302, $res->status(), "POST {$path} validation failure redirects with flash error");
            $flash = $adminSession->get('scms_flash');
            $this->assertIsArray($flash, "POST {$path} must store validation flash message");
            $this->assertSame('error', $flash['type'] ?? null, "POST {$path} invalid payload must produce error flash");
        }
    }
}
