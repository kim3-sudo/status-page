<?php

namespace Tests\Regression;

use PHPUnit\Framework\TestCase;

/**
 * Every admin entry point must be classified here, and each one must enforce what it
 * claims. A new admin file that is not listed fails the test, so it cannot ship without
 * an explicit permission decision.
 *
 * Files that do not appear in the lists below are the guard itself, the logout and
 * index routes, and static fragments. AdminGuardCoverageTest covers the guard.
 */
final class AdminPermissionCoverageTest extends TestCase
{
    // Files that check a permission before doing anything else. Each must call
    // adminRequirePermission() with the permission named here.
    private const PERMISSION_BY_FILE = [
        'addincident.php' => 'incidents:write',
        'addplannedmaintenance.php' => 'incidents:write',
        'pageaddincident.php' => 'incidents:write',
        'pageplannedmaintenance.php' => 'incidents:write',
        'pageupdateincident.php' => 'incidents:write',
        'updateincident.php' => 'incidents:write',
        'addpes.php' => 'pes:write',
        'pagepes.php' => 'pes:write',
        'addservice.php' => 'services:write',
        'addservicegroup.php' => 'services:write',
        'deleteservice.php' => 'services:write',
        'deleteservicegroup.php' => 'services:write',
        'pagemanageservicegroups.php' => 'services:write',
        'pagemanageservices.php' => 'services:write',
        'updateservice.php' => 'services:write',
        'updateservicegroup.php' => 'services:write',
        'deleteserviceapikey.php' => 'apikeys:manage',
        'newserviceapikey.php' => 'apikeys:manage',
        'pageadminapikeys.php' => 'apikeys:manage',
        'adduser.php' => 'users:manage',
        'deleteuser.php' => 'users:manage',
        'pageadminuser.php' => 'users:manage',
        'updateuser.php' => 'users:manage',
        'updatetotpadmin.php' => 'users:credentials',
        'updateuserpermissions.php' => 'users:grant',
        'pagesystemsettings.php' => 'settings:manage',
        'updatesettings.php' => 'settings:manage',
        'pagemail.php' => 'settings:manage',
        'updatemail.php' => 'settings:manage',
        'sendtestemail.php' => 'settings:manage',
        'addmonitor.php' => 'monitors:manage',
        'updatemonitor.php' => 'monitors:manage',
        'deletemonitor.php' => 'monitors:manage',
        'pagemonitors.php' => 'monitors:manage',
    ];

    // Files for the signed-in user's own account, or shown to every admin. They need only
    // the guard. pagemodals.php gates each of its sections by permission itself.
    private const SELF_SERVICE = [
        'admin.php',
        'pageoverview.php', // Gates its monitoring section by permission itself.
        'pageapikeys.php',
        'pageownpassword.php',
        'pagemodals.php',
        'updateapikeys.php',
        'updateownpassword.php',
        'updatetotp.php',
        'verifytotpenrollment.php',
    ];

    public function testEveryEntryPointIsClassified(): void
    {
        $classified = array_merge(array_keys(self::PERMISSION_BY_FILE), self::SELF_SERVICE);
        $skipped = ['_guard.php', '_guard_functions.php', 'logout.php', 'index.php', '_incidentstyleguide.php', '_pesstyleguide.php', 'words.txt'];
        foreach (glob(PROJECT_ROOT . '/admin/*') as $file) {
            $name = basename($file);
            if (in_array($name, $skipped, true)) {
                continue;
            }
            $this->assertContains($name, $classified, "$name has no permission decision in AdminPermissionCoverageTest");
        }
    }

    public function testEveryPermissionCheckedFileCallsTheRequirementForItsPermission(): void
    {
        foreach (self::PERMISSION_BY_FILE as $name => $permission) {
            $contents = (string)file_get_contents(PROJECT_ROOT . '/admin/' . $name);
            $this->assertStringContainsString(
                "adminRequirePermission(\$db, \$adminActor, '$permission')",
                $contents,
                "$name must require $permission"
            );
        }
    }

    public function testEveryEntryPointIncludesTheGuard(): void
    {
        foreach (array_merge(array_keys(self::PERMISSION_BY_FILE), self::SELF_SERVICE) as $name) {
            $this->assertStringContainsString("require('_guard.php')", (string)file_get_contents(PROJECT_ROOT . '/admin/' . $name), $name);
        }
    }

    public function testNoAdminFileDecidesAuthorizationFromTheSessionFlag(): void
    {
        // The session's superuser flag is a copy made at login. Decisions use the actor
        // loaded from the database by the guard.
        foreach (glob(PROJECT_ROOT . '/admin/*.php') as $file) {
            $contents = (string)file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression(
                "/\\\$_SESSION\\['suflag'\\]/",
                $contents,
                basename($file) . ' must not read the session superuser flag'
            );
        }
    }

    public function testTheAdminPortalOnlyIncludesPanelsTheActorMayUse(): void
    {
        $admin = (string)file_get_contents(PROJECT_ROOT . '/admin/admin.php');
        foreach (['pageaddincident.php', 'pagemanageservices.php', 'pagepes.php', 'pagesystemsettings.php', 'pageadminuser.php', 'pageadminapikeys.php'] as $panel) {
            $this->assertMatchesRegularExpression(
                "/if \\(adminCan\\(\\\$adminActor, '[a-z:]+'\\)\\) \\{ include\\('$panel'\\); \\}/",
                $admin,
                "$panel must be included only behind adminCan()"
            );
        }
    }
}
