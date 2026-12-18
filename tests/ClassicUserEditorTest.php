<?php

/**
 * @file plugins/generic/classicUserEditor/tests/ClassicUserEditorTest.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ClassicUserEditorTest
 *
 * @brief The grid the plugin serves, the roles offered for the Editorial Team
 *        page, and what the script of the user form may do.
 */

namespace APP\plugins\generic\classicUserEditor\tests;

use APP\plugins\generic\classicUserEditor\ClassicUserEditorPlugin;
use APP\plugins\generic\classicUserEditor\controllers\grid\ClassicUserGridHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PKP\controllers\grid\settings\user\UserGridHandler;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\tests\PKPTestCase;
use PKP\userGroup\UserGroup;

#[CoversClass(ClassicUserEditorPlugin::class)]
#[CoversClass(ClassicUserGridHandler::class)]
class ClassicUserEditorTest extends PKPTestCase
{
    public function testTheGridIsTheCoreOneWithOurRolesColumn(): void
    {
        $this->assertTrue(is_subclass_of(ClassicUserGridHandler::class, UserGridHandler::class));
        $this->assertSame(
            'plugins.generic.classicUserEditor.controllers.grid.ClassicUserGridHandler',
            ClassicUserEditorPlugin::USER_GRID_COMPONENT
        );
    }

    public function testOnlyTheComponentOfThePluginIsAnswered(): void
    {
        $plugin = new ClassicUserEditorPlugin();

        $component = ClassicUserEditorPlugin::USER_GRID_COMPONENT;
        $op = 'fetchGrid';
        $instance = null;
        $this->assertSame(Hook::ABORT, $plugin->setupGridHandler('LoadComponentHandler', [&$component, &$op, &$instance]));
        $this->assertInstanceOf(ClassicUserGridHandler::class, $instance);

        $other = 'grid.settings.user.UserGridHandler';
        $instance = null;
        $this->assertSame(Hook::CONTINUE, $plugin->setupGridHandler('LoadComponentHandler', [&$other, &$op, &$instance]));
        $this->assertNull($instance);
    }

    public function testOnlyMastheadRolesAreOfferedForTheEditorialTeamPage(): void
    {
        $contextId = (int) UserGroup::query()->whereNotNull('context_id')->value('context_id');
        if (!$contextId) {
            $this->markTestSkipped('The installation has no journal with user groups.');
        }

        $offered = (new ClassicUserEditorPlugin())->getMastheadUserGroupIds($contextId);
        $this->assertSame($offered, array_values(array_unique($offered)));

        $expected = UserGroup::withContextIds([$contextId])->masthead(true)->excludeRoles([Role::ROLE_ID_REVIEWER])->get()
            ->map(fn (UserGroup $userGroup) => (int) $userGroup->id)->values()->all();
        $this->assertSame($expected, $offered);

        // Reviewers are listed by their completed reviews, never by role.
        $reviewerIds = UserGroup::withContextIds([$contextId])->withRoleIds([Role::ROLE_ID_REVIEWER])->get()
            ->map(fn (UserGroup $userGroup) => (int) $userGroup->id)->all();
        $this->assertSame([], array_intersect($offered, $reviewerIds));
    }

    public function testAppearOnMastheadKeepsOnlyTheEditorialTeamRoles(): void
    {
        $contextId = (int) UserGroup::query()->whereNotNull('context_id')->value('context_id');
        if (!$contextId) {
            $this->markTestSkipped('The installation has no journal with user groups.');
        }

        $plugin = new ClassicUserEditorPlugin();
        // What the core form offers: every role of the journal.
        $offered = UserGroup::withContextIds([$contextId])->get()
            ->mapWithKeys(fn (UserGroup $userGroup) => [(int) $userGroup->id => 'role ' . $userGroup->id])
            ->all();

        $choices = $plugin->getMastheadChoices($offered, $contextId);
        $this->assertEqualsCanonicalizing($plugin->getMastheadUserGroupIds($contextId), array_keys($choices));
        // Names and ids are kept as the core form assigned them.
        foreach ($choices as $id => $name) {
            $this->assertSame($offered[$id], $name);
        }
    }

    public function testRolesLeftOutOfTheListKeepWhatTheCoreFormWouldSave(): void
    {
        $contextId = (int) UserGroup::query()->whereNotNull('context_id')->value('context_id');
        if (!$contextId) {
            $this->markTestSkipped('The installation has no journal with user groups.');
        }

        $plugin = new ClassicUserEditorPlugin();
        $eligible = $plugin->getMastheadUserGroupIds($contextId);
        $others = UserGroup::withContextIds([$contextId])->get()
            ->map(fn (UserGroup $userGroup) => (int) $userGroup->id)
            ->diff($eligible)->values()->all();

        // A user with no assignment: every role left out of the list counts as
        // "on the masthead", core's default for a role assigned now.
        $nobody = 2147483000;
        $saved = $plugin->getMastheadToSubmit($contextId, $nobody, []);
        sort($saved);
        $expected = $others;
        sort($expected);
        $this->assertSame($expected, $saved);

        // What was ticked in the list is kept, once.
        $ticked = array_slice($eligible, 0, 1);
        $saved = $plugin->getMastheadToSubmit($contextId, $nobody, array_merge($ticked, $ticked));
        $this->assertSame(count($saved), count(array_unique($saved)));
        $this->assertSame([], array_diff($ticked, $saved));
        // A role of the list that was not ticked is not added.
        $this->assertSame([], array_intersect(array_diff($eligible, $ticked), $saved));
    }

    public function testEachMastheadOptionShowsOnlyWhileItsRoleIsChecked(): void
    {
        $plugin = new ClassicUserEditorPlugin();
        $style = $plugin->getMastheadStyle([3, 5]);

        $this->assertStringStartsWith('<style data-classic-user-editor>', $style);
        $this->assertStringNotContainsString('<script', $style);
        foreach (['#userDetailsForm', '#userRoleForm'] as $form) {
            $this->assertStringContainsString($form . ':not(:has(input[name="userGroupIds[]"][value="3"]:checked)) li:has(input[name="mastheadUserGroupIds[]"][value="3"])', $style);
            $this->assertStringContainsString($form . ':not(:has(input[name="userGroupIds[]"][value="3"]:checked, input[name="userGroupIds[]"][value="5"]:checked)) ul:has(input[name="mastheadUserGroupIds[]"])', $style);
        }

        // Inserted once, right after the opening tag of the user forms only.
        $form = '<div><form class="pkp_form" id="userDetailsForm" method="post"><p>x</p></form></div>';
        $once = $plugin->addMastheadStyle($form, $style);
        $this->assertSame('<div><form class="pkp_form" id="userDetailsForm" method="post">' . $style . '<p>x</p></form></div>', $once);
        $this->assertSame($once, $plugin->addMastheadStyle($once, $style));
        $other = '<form class="pkp_form" id="userEmailForm"></form>';
        $this->assertSame($other, $plugin->addMastheadStyle($other, $style));

        // No Editorial Team role in the journal: the empty list is hidden.
        $this->assertStringContainsString('ul.checkbox_and_radiobutton:not(:has(input))', $plugin->getMastheadStyle([]));
    }

    public function testTheCoreFormsAreHookedAndNoScriptIsShipped(): void
    {
        $this->assertSame(['userdetailsform', 'userroleform'], ClassicUserEditorPlugin::USER_FORMS);
        $this->assertDirectoryDoesNotExist(dirname(__DIR__) . '/js');
        $source = (string) file_get_contents(dirname(__DIR__) . '/ClassicUserEditorPlugin.php');
        $this->assertStringNotContainsString('addJavaScript', $source);
        $this->assertStringNotContainsString('addStyleSheet', $source);
    }

    public function testTheTabOfThePluginIsAddedToTheUsersAndRolesPage(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__) . '/templates/accessTab.tpl');
        // The hook is called inside <tabs>, so the output has to be a complete <tab>.
        $this->assertStringStartsWith('{**', $template);
        $this->assertStringContainsString('<tab id="classicUserEditor"', $template);
        $this->assertStringContainsString('{load_url_in_div', $template);
        $this->assertStringContainsString('inVueEl=true', $template);
    }
}
