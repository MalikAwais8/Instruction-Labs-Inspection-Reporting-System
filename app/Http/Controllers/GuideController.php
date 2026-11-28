<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PermissionService;
use App\Services\SettingService;
use App\Support\HttpException;

final class GuideController extends Controller
{
    private function isSystemAdministrator(): bool
    {
        $user = $this->user();

        return $user !== null && (PermissionService::isOwner($user) || $this->can('system.config'));
    }

    private function userGuidesAllowed(): bool
    {
        return SettingService::bool('guides.allow_user_guides', false)
            && $this->can('guides.view_user_guides');
    }

    private function guidelinesAllowed(): bool
    {
        return SettingService::bool('guides.allow_guidelines', false)
            && $this->can('guides.view_guidelines');
    }

    /**
     * Consolidated, read-only reference for the guidance that used to appear
     * inline on operational screens. Limited to system administrators unless
     * an administrator enables the Guidelines page for other users.
     */
    public function guidelines()
    {
        if (!$this->isSystemAdministrator() && !$this->guidelinesAllowed()) {
            throw new HttpException(403, 'This page is not available for your account.');
        }

        return $this->view('guides/guidelines', [
            'title' => 'Guidelines',
        ]);
    }

    public function admin()
    {
        if (!$this->isSystemAdministrator() && !$this->can('settings.guides.manage')) {
            throw new HttpException(403, 'Forbidden.');
        }

        return $this->view('guides/admin', [
            'title' => 'System Guide (Admin)',
        ]);
    }

    public function walkthrough()
    {
        if (!$this->isSystemAdministrator() && !$this->can('settings.guides.manage')) {
            throw new HttpException(403, 'Forbidden.');
        }

        return $this->view('guides/walkthrough', [
            'title' => 'System Walkthrough (Administrator)',
        ]);
    }

    public function executive()
    {
        $user = $this->user();
        $eligible = $user !== null && ($this->isSystemAdministrator() || $this->can('inspections.submit'));
        $allowed = $this->isSystemAdministrator() || $this->userGuidesAllowed();

        if (!$eligible || !$allowed) {
            throw new HttpException(403, 'This guide is not available for your account.');
        }

        return $this->view('guides/executive', [
            'title' => 'Guide for IT Executives',
        ]);
    }

    public function authority()
    {
        $user = $this->user();
        $eligible = $user !== null && ($this->isSystemAdministrator() || $this->canAny(['reports.view', 'inspections.view_all']));
        $allowed = $this->isSystemAdministrator() || $this->userGuidesAllowed();

        if (!$eligible || !$allowed) {
            throw new HttpException(403, 'This guide is not available for your account.');
        }

        return $this->view('guides/authority', [
            'title' => 'Guide for Higher Authorities',
        ]);
    }
}
