<?php

namespace App\Traits;

use App\Models\CrmUser;
use App\Models\Lead;
use App\Models\Quotation;
use App\Support\CrmPermissions;
use Illuminate\Http\Request;

/**
 * Sales Executive → only their assigned records.
 * Sales Manager → self + executives where manager = SM name.
 * Admin / Order Team / Account Team → all records.
 */
trait ScopesCrmOwnData
{
    protected function crmUser(): ?CrmUser
    {
        $user = request()->user('crm') ?: auth('crm')->user();

        return $user instanceof CrmUser ? $user : null;
    }

    /** Admin / Order / Account can see everyone's data. */
    protected function crmSeesAll(?CrmUser $user = null): bool
    {
        $user = $user ?: $this->crmUser();
        if (!$user) {
            return false;
        }

        return CrmPermissions::seesAllRecords($user);
    }

    protected function crmSeesTeam(?CrmUser $user = null): bool
    {
        $user = $user ?: $this->crmUser();
        if (!$user) {
            return false;
        }

        return CrmPermissions::seesTeamRecords($user);
    }

    /**
     * Force list APIs to own / team scope when user cannot see all.
     * - SE: crm_own_scope_user
     * - Sales Manager: crm_team_scope_user
     */
    protected function applyOwnDataFilter(Request $request): void
    {
        $user = $this->crmUser();
        if (!$user || $this->crmSeesAll($user)) {
            return;
        }

        if ($this->crmSeesTeam($user)) {
            $request->attributes->set('crm_team_scope_user', $user);
            // Do not force assigned_to — SM sees whole team unless they filter one SE
            return;
        }

        $request->merge([
            'assigned_to' => $user->name,
            'employee' => $user->name,
        ]);
        $request->attributes->set('crm_own_scope_user', $user);
    }

    /**
     * Apply own / team assignee scope on a leads or quotations query.
     * Returns true when a scope was applied (caller should skip global assigned_to admin filter).
     */
    protected function applyAssigneeListScope($query, Request $request): bool
    {
        $teamManager = $request->attributes->get('crm_team_scope_user');
        $owner = $request->attributes->get('crm_own_scope_user');

        if ($teamManager instanceof CrmUser) {
            $filterName = trim((string) ($request->input('assigned_to') ?: $request->input('employee') ?: ''));
            if ($filterName !== '') {
                $member = $this->crmResolveTeamMember($teamManager, $filterName);
                if ($member) {
                    $query->forEmployee($member);
                } else {
                    $query->whereRaw('1 = 0');
                }
            } else {
                $query->forTeam($teamManager);
            }

            return true;
        }

        if ($owner instanceof CrmUser) {
            $query->forEmployee($owner);

            return true;
        }

        return false;
    }

    protected function crmResolveTeamMember(CrmUser $manager, string $assigned): ?CrmUser
    {
        $assigned = trim($assigned);
        if ($assigned === '') {
            return null;
        }

        foreach ($manager->teamMemberUsers() as $member) {
            $keys = array_map('strtolower', Lead::assigneeKeys($member));
            if (in_array(strtolower($assigned), $keys, true)) {
                return $member;
            }
            if (strcasecmp(trim((string) $member->name), $assigned) === 0) {
                return $member;
            }
            if (ctype_digit($assigned) && (int) $member->id === (int) $assigned) {
                return $member;
            }
        }

        return null;
    }

    protected function crmTeamAssigneeKeys(?CrmUser $user = null): array
    {
        $user = $user ?: $this->crmUser();
        if (!$user) {
            return [];
        }

        $keys = [];
        foreach ($user->teamMemberUsers() as $member) {
            foreach (Lead::assigneeKeys($member) as $key) {
                $keys[] = strtolower(trim((string) $key));
            }
        }

        return array_values(array_unique(array_filter($keys)));
    }

    protected function crmScopeLeads($query, ?Request $request = null)
    {
        $request = $request ?: request();
        if ($this->applyAssigneeListScope($query, $request)) {
            return $query;
        }

        $user = !$this->crmSeesAll() ? $this->crmUser() : null;
        if ($user instanceof CrmUser && $this->crmSeesTeam($user)) {
            return $query->forTeam($user);
        }
        if ($user instanceof CrmUser) {
            return $query->forEmployee($user);
        }

        return $query;
    }

    protected function crmScopeQuotations($query, ?Request $request = null)
    {
        return $this->crmScopeLeads($query, $request);
    }

    protected function crmOwnsLead(Lead $lead, ?CrmUser $user = null): bool
    {
        $user = $user ?: $this->crmUser();
        if (!$user || $this->crmSeesAll($user)) {
            return true;
        }

        $assigned = strtolower(trim((string) $lead->assigned_to));
        if ($this->crmSeesTeam($user)) {
            return $assigned !== '' && in_array($assigned, $this->crmTeamAssigneeKeys($user), true);
        }

        $keys = array_map('strtolower', Lead::assigneeKeys($user));

        return in_array($assigned, $keys, true);
    }

    protected function crmOwnsQuotation(Quotation $quotation, ?CrmUser $user = null): bool
    {
        $user = $user ?: $this->crmUser();
        if (!$user || $this->crmSeesAll($user)) {
            return true;
        }

        $keys = $this->crmSeesTeam($user)
            ? $this->crmTeamAssigneeKeys($user)
            : array_map('strtolower', Lead::assigneeKeys($user));

        $quoteAssigned = strtolower(trim((string) ($quotation->assigned_to ?? '')));

        if ($quoteAssigned !== '' && in_array($quoteAssigned, $keys, true)) {
            return true;
        }

        if ((int) ($quotation->discount_requested_by ?? 0) === (int) $user->id) {
            return true;
        }

        // Team: also allow discount_requested_by of team members
        if ($this->crmSeesTeam($user) && (int) ($quotation->discount_requested_by ?? 0) > 0) {
            $teamIds = $user->teamMemberUsers()->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (in_array((int) $quotation->discount_requested_by, $teamIds, true)) {
                return true;
            }
        }

        if ($quoteAssigned === '') {
            $lead = $quotation->relationLoaded('lead') ? $quotation->lead : $quotation->lead()->first();
            if ($lead && $this->crmOwnsLead($lead, $user)) {
                return true;
            }
        }

        return false;
    }

    protected function crmForbiddenOwnData()
    {
        return response()->json([
            'success' => false,
            'message' => 'You can only access your own leads and quotations.',
            'data' => null,
        ], 403);
    }
}
