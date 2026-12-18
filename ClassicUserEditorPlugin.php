<?php

/**
 * @file plugins/generic/classicUserEditor/ClassicUserEditorPlugin.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ClassicUserEditorPlugin
 *
 * @brief Gives managers and administrators direct user editing back (given
 *        name, family name, email and roles) by adding a tab with the classic
 *        user grid to Settings > Users & Roles. The OJS 3.5 invitation manager
 *        keeps working alongside it.
 *
 *        Everything runs on the server, through core hooks: no core file and
 *        no core template is replaced, and no script is added to the page.
 */

namespace APP\plugins\generic\classicUserEditor;

use APP\core\Application;
use APP\plugins\generic\classicUserEditor\controllers\grid\ClassicUserGridHandler;
use APP\template\TemplateManager;
use PKP\controllers\grid\settings\user\form\UserForm;
use PKP\core\PKPApplication;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\userGroup\relationships\UserUserGroup;
use PKP\userGroup\UserGroup;

class ClassicUserEditorPlugin extends GenericPlugin
{
    /**
     * The grid this plugin serves: the classic user grid still shipped with
     * pkp-lib 3.5, subclassed so that the Roles column also lists assignments
     * inherited from OJS 3.3. See ClassicUserGridHandler.
     */
    public const USER_GRID_COMPONENT = 'plugins.generic.classicUserEditor.controllers.grid.ClassicUserGridHandler';

    /**
     * The core forms that hold the "Appear on Masthead" checkboxes: the user
     * form and the roles form shown after a user is created.
     */
    public const USER_FORMS = ['userdetailsform', 'userroleform'];

    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null): bool
    {
        if (!parent::register($category, $path, $mainContextId)) {
            return false;
        }
        if (Application::isUnderMaintenance() || !$this->getEnabled($mainContextId)) {
            return true;
        }

        // Append the tab at the end of the Users & Roles page.
        Hook::add('Template::Settings::access', $this->addUsersTab(...));

        // "Appear on Masthead" only for the roles shown on the Editorial Team page,
        // each one only while its role is checked (style sheet of the Users & Roles page).
        Hook::add('TemplateManager::display', $this->addMastheadStyle(...));
        foreach (self::USER_FORMS as $form) {
            Hook::add($form . '::display', $this->limitMastheadChoices(...));
            Hook::add($form . '::validate', $this->keepMastheadOfOtherRoles(...));
        }

        // Serve the grid the tab asks for.
        Hook::add('LoadComponentHandler', $this->setupGridHandler(...));

        return true;
    }

    /**
     * Hook Template::Settings::access — returns the markup of an extra tab.
     * The hook is called inside the <tabs> component of management/access.tpl,
     * so the output has to be a complete <tab> element.
     *
     * @param array $args [&$params, $smarty, &$output]
     */
    public function addUsersTab(string $hookName, array $args): bool
    {
        $templateMgr = $args[1];
        $output = &$args[2];

        $request = Application::get()->getRequest();
        $context = $request->getContext();
        if (!$context) {
            return Hook::CONTINUE;
        }

        $gridUrl = $request->getDispatcher()->url(
            $request,
            PKPApplication::ROUTE_COMPONENT,
            $context->getPath(),
            self::USER_GRID_COMPONENT,
            'fetchGrid'
        );

        $templateMgr->assign('classicUserEditorGridUrl', $gridUrl);
        $output .= $templateMgr->fetch($this->getTemplateResource('accessTab.tpl'));

        return Hook::CONTINUE;
    }

    /**
     * Hooks userdetailsform::display and userroleform::display — the core form
     * lists every role of the journal under "Appear on Masthead", all checked,
     * including roles the person does not have and roles that never appear on
     * the Editorial Team page (Author, Reader...).
     *
     * Only the roles that do appear there are kept in the list. The style
     * sheet of addMastheadStyle() then shows each of them only while its role
     * is checked under "Roles".
     *
     * The hook runs inside Form::fetch(), after the form assigned its template
     * variables and before the template is rendered.
     *
     * @param array $args [$form, &$output]
     */
    public function limitMastheadChoices(string $hookName, array $args): bool
    {
        $context = Application::get()->getRequest()->getContext();
        if (!$context || !($args[0] instanceof UserForm)) {
            return Hook::CONTINUE;
        }

        $templateMgr = TemplateManager::getManager(Application::get()->getRequest());
        $offered = $templateMgr->getTemplateVars('defaultMastheadUserGroups');
        if (!is_array($offered)) {
            return Hook::CONTINUE;
        }

        $templateMgr->assign('defaultMastheadUserGroups', $this->getMastheadChoices($offered, $context->getId()));

        return Hook::CONTINUE;
    }

    /**
     * Hook TemplateManager::display — on the Users & Roles page, where the user
     * forms open, registers the style sheet of getMastheadStyle() through the
     * template manager (inline, backend), as the 3.5 invitations ask about the
     * masthead only for the role being given. No script.
     *
     * @param array $args [$templateMgr, &$template, &$output]
     */
    public function addMastheadStyle(string $hookName, array $args): bool
    {
        [$templateMgr, $template] = $args;
        $context = Application::get()->getRequest()->getContext();
        if ($template !== 'management/access.tpl' || !$context) {
            return Hook::CONTINUE;
        }

        $templateMgr->addStyleSheet(
            'classicUserEditorMasthead',
            $this->getMastheadStyle($this->getMastheadUserGroupIds($context->getId())),
            ['inline' => true, 'contexts' => ['backend']]
        );

        return Hook::CONTINUE;
    }

    /**
     * CSS that shows the "Appear on Masthead" option of a role only while that
     * role is checked under "Roles", and hides the heading while none is.
     *
     * @param int[] $userGroupIds the roles offered under "Appear on Masthead"
     */
    public function getMastheadStyle(array $userGroupIds): string
    {
        $forms = ['#userDetailsForm', '#userRoleForm'];
        $role = fn (int $id) => 'input[name="userGroupIds[]"][value="' . $id . '"]:checked';
        $masthead = fn (int $id) => 'li:has(input[name="mastheadUserGroupIds[]"][value="' . $id . '"])';
        $list = 'ul:has(input[name="mastheadUserGroupIds[]"])';

        $rules = [];
        foreach ($forms as $form) {
            foreach (array_map('intval', $userGroupIds) as $id) {
                $rules[] = $form . ':not(:has(' . $role($id) . ')) ' . $masthead($id);
            }
            $any = $userGroupIds ? implode(', ', array_map($role, array_map('intval', $userGroupIds))) : 'input[name="userGroupIds[]"]:checked:not(:checked)';
            $rules[] = $form . ':not(:has(' . $any . ')) ' . $list;
            $rules[] = $form . ' ul.checkbox_and_radiobutton:not(:has(input))';
        }

        return implode(",\n", $rules) . ' { display: none; }';
    }

    /**
     * Hooks userdetailsform::validate and userroleform::validate — runs after
     * the submitted values were read and before they are saved.
     *
     * The roles left out of the list by limitMastheadChoices() submit no
     * checkbox, and the core form would save them as "not on the masthead".
     * They are submitted here exactly as the untouched core checkbox would
     * have been: the value the assignment already has, or core's default for
     * a role assigned now.
     *
     * @param array $args [$form, &$value]
     */
    public function keepMastheadOfOtherRoles(string $hookName, array $args): bool
    {
        $form = $args[0];
        $context = Application::get()->getRequest()->getContext();
        if (!$context || !($form instanceof UserForm) || !$form->userId || !$form->getData('userGroupIds')) {
            return Hook::CONTINUE;
        }

        $form->setData(
            'mastheadUserGroupIds',
            $this->getMastheadToSubmit($context->getId(), (int) $form->userId, (array) ($form->getData('mastheadUserGroupIds') ?? []))
        );

        return Hook::CONTINUE;
    }

    /**
     * Hook LoadComponentHandler — answers with the grid this plugin ships.
     *
     * @param array $args [&$component, &$op, &$componentInstance]
     */
    public function setupGridHandler(string $hookName, array $args): bool
    {
        $component = &$args[0];
        $componentInstance = &$args[2];

        if ($component !== self::USER_GRID_COMPONENT) {
            return Hook::CONTINUE;
        }

        $componentInstance = new ClassicUserGridHandler();

        return Hook::ABORT;
    }

    /**
     * Journal roles that may appear on the Editorial Team page: those flagged
     * for the masthead under Roles, reviewers excluded (core lists reviewers by
     * their completed reviews, not by role).
     *
     * @return int[]
     */
    public function getMastheadUserGroupIds(int $contextId): array
    {
        return UserGroup::withContextIds([$contextId])
            ->masthead(true)
            ->excludeRoles([Role::ROLE_ID_REVIEWER])
            ->get()
            ->map(fn (UserGroup $userGroup) => (int) $userGroup->id)
            ->values()
            ->all();
    }

    /**
     * The "Appear on Masthead" choices of the core form ([user group id =>
     * name]) restricted to the roles shown on the Editorial Team page.
     *
     * @param array<int,string> $offered
     *
     * @return array<int,string>
     */
    public function getMastheadChoices(array $offered, int $contextId): array
    {
        return array_intersect_key($offered, array_flip($this->getMastheadUserGroupIds($contextId)));
    }

    /**
     * The masthead user group ids to save for a user: the ones submitted, plus
     * the roles that were not offered (see getMastheadChoices()) whose
     * assignment is not already off the masthead — what their untouched core
     * checkbox would have submitted.
     *
     * @param int[] $submitted
     *
     * @return int[]
     */
    public function getMastheadToSubmit(int $contextId, int $userId, array $submitted): array
    {
        $otherUserGroupIds = UserGroup::withContextIds([$contextId])->get()
            ->map(fn (UserGroup $userGroup) => (int) $userGroup->id)
            ->diff($this->getMastheadUserGroupIds($contextId))
            ->all();

        $offUserGroupIds = UserUserGroup::query()
            ->withUserId($userId)
            ->withActive()
            ->withMastheadOff()
            ->get()
            ->map(fn (UserUserGroup $userUserGroup) => (int) $userUserGroup->userGroupId)
            ->all();

        return array_values(array_unique(array_merge(
            array_map('intval', $submitted),
            array_values(array_diff($otherUserGroupIds, $offUserGroupIds))
        )));
    }

    /**
     * @copydoc Plugin::getContextSpecificPluginSettingsFile()
     */
    public function getContextSpecificPluginSettingsFile(): string
    {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.classicUserEditor.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription(): string
    {
        return __('plugins.generic.classicUserEditor.description');
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\classicUserEditor\ClassicUserEditorPlugin', '\ClassicUserEditorPlugin');
}
