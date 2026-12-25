<?php

namespace App\Policies;

use App\Enums\ExportStatus;
use App\Enums\PermissionName;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReportExportPolicy
{
    /**
     * Export the full table or the dashboard. What is on the page can be
     * exported, so it needs the permission to see it too.
     */
    public function create(User $user): bool
    {
        return $user->can(PermissionName::ViewReports) && $user->can(PermissionName::ExportReports);
    }

    /**
     * A file holds what its owner may see, so nobody else can download it.
     */
    public function download(User $user, ReportExport $reportExport): Response
    {
        return $this->create($user)
            && $reportExport->user_id === $user->id
            && $reportExport->status === ExportStatus::Ready
            && ! $reportExport->isExpired()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
