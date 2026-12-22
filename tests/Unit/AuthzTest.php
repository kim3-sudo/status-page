<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once PROJECT_ROOT . '/lib/authz.php';

final class AuthzTest extends TestCase
{
    private function user(array $grants = [], bool $superuser = false, ?array $scopes = null, string $via = 'session'): \Principal
    {
        return new \Principal(7, $superuser, array_fill_keys($grants, true), $scopes, $via);
    }

    public function testSuperuserHoldsEveryKnownPermission(): void
    {
        $super = $this->user([], true);
        foreach (array_keys(AUTHZ_CATALOGUE) as $permission) {
            $this->assertTrue(authzCan($super, $permission), "superuser should hold $permission");
        }
    }

    public function testUnknownPermissionIsDeniedEvenForSuperuser(): void
    {
        $super = $this->user([], true);
        $decision = authzDecide($super, 'users:delete-everything');
        $this->assertFalse($decision['allowed']);
        $this->assertSame('unknown permission', $decision['reason']);
    }

    public function testBaselinePermissionsNeedNoGrant(): void
    {
        $plain = $this->user();
        $this->assertTrue(authzCan($plain, 'status:read'));
        $this->assertTrue(authzCan($plain, 'services:read'));
        $this->assertTrue(authzCan($plain, 'incidents:read'));
        $this->assertFalse(authzCan($plain, 'incidents:write'));
    }

    public function testGrantedPermissionIsAllowedAndOthersAreNot(): void
    {
        $responder = $this->user(['incidents:write']);
        $this->assertTrue(authzCan($responder, 'incidents:write'));
        $this->assertFalse(authzCan($responder, 'services:write'));
        $this->assertFalse(authzCan($responder, 'users:manage'));
    }

    public function testSuperuserOnlyPermissionsAreDeniedToOthersEvenWhenStored(): void
    {
        // A row in user_permissions must not confer a superuser-only permission.
        $admin = $this->user(['audit:policy', 'users:credentials', 'users:grant']);
        foreach (['audit:policy', 'users:credentials', 'users:grant'] as $permission) {
            $decision = authzDecide($admin, $permission);
            $this->assertFalse($decision['allowed'], $permission);
            $this->assertSame('superuser only', $decision['reason']);
        }
    }

    public function testKeyScopesNarrowTheOwnersPermissions(): void
    {
        // The owner is a superuser, but the key only carries status:read.
        $key = $this->user([], true, ['status:read'], 'key');
        $this->assertTrue(authzCan($key, 'status:read'));
        $decision = authzDecide($key, 'incidents:read');
        $this->assertFalse($decision['allowed']);
        $this->assertSame('not in the key scopes', $decision['reason']);
    }

    public function testKeyScopeCannotWidenWhatTheOwnerHolds(): void
    {
        // The key asks for incidents:write, but its owner has no grant for it.
        $key = $this->user([], false, ['incidents:write'], 'key');
        $this->assertFalse(authzCan($key, 'incidents:write'));
    }

    public function testKeyScopeOnlyAppliesWhenTheOwnerAlsoHoldsIt(): void
    {
        $key = $this->user(['incidents:write'], false, ['incidents:write', 'status:read'], 'key');
        $this->assertTrue(authzCan($key, 'incidents:write'));
        $this->assertFalse(authzCan($key, 'services:read'), 'a scope list also excludes baseline permissions it omits');
    }

    public function testNullScopesDoNotNarrow(): void
    {
        $owner = $this->user(['incidents:write'], false, null, 'key');
        $this->assertTrue(authzCan($owner, 'incidents:write'));
    }

    public function testEffectivePermissionsForPlainAccountAreTheBaseline(): void
    {
        $this->assertSame(
            ['status:read', 'services:read', 'incidents:read'],
            authzEffectivePermissions($this->user())
        );
    }

    public function testEffectivePermissionsForSuperuserAreEverything(): void
    {
        $this->assertSame(array_keys(AUTHZ_CATALOGUE), authzEffectivePermissions($this->user([], true)));
    }

    public function testGrantablePermissionsExcludeBaselineAndSuperuserOnly(): void
    {
        $grantable = authzGrantablePermissions();
        $this->assertNotContains('status:read', $grantable);
        $this->assertNotContains('users:grant', $grantable);
        $this->assertNotContains('audit:policy', $grantable);
        $this->assertContains('incidents:write', $grantable);
        $this->assertContains('users:manage', $grantable);
    }

    public function testUpgradeGrantsAreAllGrantable(): void
    {
        foreach (AUTHZ_UPGRADE_GRANTS as $permission) {
            $this->assertContains($permission, authzGrantablePermissions(), $permission);
        }
    }

    public function testCatalogueEntriesAreWellFormed(): void
    {
        foreach (AUTHZ_CATALOGUE as $permission => $meta) {
            $this->assertMatchesRegularExpression('/^[a-z]+:[a-z]+$/', $permission);
            $this->assertNotSame('', $meta['label']);
            $this->assertFalse($meta['baseline'] && $meta['superuser_only'], "$permission cannot be both baseline and superuser-only");
        }
    }

    public function testBaselinePermissionsAreAvailableAsKeyScopes(): void
    {
        foreach (AUTHZ_CATALOGUE as $permission => $meta) {
            if ($meta['baseline']) {
                $this->assertTrue($meta['api'], "$permission is baseline, so it must be usable by API keys");
            }
        }
    }

    public function testValidateKeyScopesKeepsOnlyHeldApiPermissionsInCatalogueOrder(): void
    {
        $owner = $this->user(['incidents:write']);
        [$scopes, $problems] = authzValidateKeyScopes(['incidents:write', 'incidents:read', 'incidents:write'], $owner);
        $this->assertSame(['incidents:read', 'incidents:write'], $scopes);
        $this->assertSame([], $problems);
    }

    public function testValidateKeyScopesRefusesPermissionsTheOwnerLacks(): void
    {
        $owner = $this->user(['incidents:write']);
        [$scopes, $problems] = authzValidateKeyScopes(['incidents:write', 'services:write'], $owner);
        $this->assertSame(['incidents:write'], $scopes);
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('services:write', $problems[0]);
    }

    public function testValidateKeyScopesRefusesNonApiAndUnknownPermissions(): void
    {
        $super = $this->user([], true);
        [, $problems] = authzValidateKeyScopes(['users:manage', 'made:up', 42], $super);
        $this->assertCount(3, $problems);
    }

    public function testValidateKeyScopesRequiresAtLeastOneScope(): void
    {
        [$scopes, $problems] = authzValidateKeyScopes([], $this->user());
        $this->assertSame([], $scopes);
        $this->assertSame(['Choose at least one API permission for the key.'], $problems);
    }

    public function testScopeColumnRoundTrip(): void
    {
        $this->assertNull(apiKeyScopesFromColumn(null));
        $this->assertNull(apiKeyScopesFromColumn('   '));
        $this->assertSame(['incidents:read', 'status:read'], apiKeyScopesFromColumn('incidents:read,status:read'));
        $this->assertSame(['status:read'], apiKeyScopesFromColumn(' status:read , '));
        $this->assertNull(apiKeyScopesToColumn(null));
        $this->assertSame('incidents:read,status:read', apiKeyScopesToColumn(['incidents:read', 'status:read']));
    }

    public function testSessionArrayStillGivesSuperuserRightsOnlyFromTheFlag(): void
    {
        $this->assertTrue(authzCan(authzActor(['id' => 3, 'suflag' => 1]), 'audit:policy'));
        $this->assertFalse(authzCan(authzActor(['id' => 3, 'suflag' => 0]), 'audit:policy'));
        $this->assertFalse(authzCan(authzActor([]), 'audit:policy'));
    }

    public function testAuditPolicySettingUsesThePrincipal(): void
    {
        require_once PROJECT_ROOT . '/lib/audit.php';
        $admin = new \Principal(5, false, ['settings:manage' => true]);
        $this->assertNotNull(settingWriteError('audit_policy', 'soft', $admin));
        $super = new \Principal(1, true);
        $this->assertNull(settingWriteError('audit_policy', 'soft', $super));
        $this->assertNotNull(settingWriteError('audit_policy', 'off', $super), 'only strict or soft');
        $this->assertNull(settingWriteError('footer_org', 'anything', $admin));
    }
}
