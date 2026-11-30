<?php

declare(strict_types=1);

namespace Gfh\Tests\Database\Scms;

use Gfh\Core\Scms\ScmsService;
use Gfh\Tests\Support\ScmsDatabaseTestCase;

final class RoleMatrixTest extends ScmsDatabaseTestCase
{
    private const ROLE_USERS = [
        'admin' => 'USR-01',
        'cashier' => 'USR-02',
        'kitchen' => 'USR-04',
        'inventory' => 'USR-05',
        'procurement' => 'USR-06',
    ];

    public function testUnauthenticatedRequestsRedirectToLoginHtml(): void
    {
        $anonSession = $this->makeSession(null);
        foreach (['dashboard.html', 'orders.html', 'inventory.html', 'procurement.html', 'settings.html'] as $page) {
            $res = $this->getPage('/' . $page, $anonSession);
            $this->assertSame(302, $res->status(), "Unauthenticated GET /{$page} must redirect to login");
            $this->assertStringEndsWith('/login.html', (string) ($res->headers()['Location'] ?? ''));
        }
    }

    public function testEveryPageAcrossEveryRoleReturns200WhenAllowedAnd403WhenForbidden(): void
    {
        $checkedPairs = 0;

        foreach (ScmsService::PAGE_ROLES as $page => $allowedRoles) {
            foreach (self::ROLE_USERS as $role => $userId) {
                $session = $this->makeSession($userId);
                $response = $this->getPage('/' . $page, $session);
                $expectedStatus = in_array($role, $allowedRoles, true) ? 200 : 403;

                $this->assertSame(
                    $expectedStatus,
                    $response->status(),
                    sprintf('GET /%s as role "%s" (%s) expected %d, got %d', $page, $role, $userId, $expectedStatus, $response->status()),
                );
                $checkedPairs++;
            }
        }

        // All 33 pages × 5 roles = 165 page-role combinations verified
        $this->assertSame(count(ScmsService::PAGE_ROLES) * count(self::ROLE_USERS), $checkedPairs);
    }
}
