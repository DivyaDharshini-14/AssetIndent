<?php

namespace App\Http\Middleware;

use App\Models\ApprovalDelegation;
use App\Models\Indent;
use App\Models\PurchaseOrder;
use App\Services\Procurement\ApprovalWorkflowService;
use App\Services\Procurement\PurchaseOrderApprovalService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * Supports Spatie-style OR lists:
     * middleware('permission:rfq.view|rfqs:view')
     *
     * Access follows assigned permissions only.
     * Super Admin bypasses so platform owners always retain access.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        // Only Super Admin has unrestricted route access.
        try {
            if ($user->hasAnyRole(['superadmin', 'Super Admin'])) {
                return $next($request);
            }
        } catch (\Throwable) {
            // Missing role definitions should not block permission checks.
        }

        $required = [];
        foreach ($permissions as $permission) {
            foreach (explode('|', $permission) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $required[] = $part;
                }
            }
        }

        if ($required === [] || $user->canAny($required)) {
            return $next($request);
        }

        if ($this->allowsActiveDelegate($request, $user, $required)) {
            return $next($request);
        }

        abort(403, 'Unauthorized action.');
    }

    /**
     * Allow an active delegate without approve/view permission to access ONLY delegated approval items
     * during the active Asia/Kolkata date range.
     *
     * @param  list<string>  $required
     */
    private function allowsActiveDelegate(Request $request, $user, array $required): bool
    {
        if (! ApprovalDelegation::hasActiveDelegationForUser((int) $user->id)) {
            return false;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        $indentApprovalPerms = ['indents:approve', 'indents:view', 'indents:reject', 'indents:send-back'];
        if (array_intersect($required, $indentApprovalPerms) !== []) {
            if (in_array($routeName, ['indents.approve', 'indents.reject', 'indents.send-back', 'indents.show'], true)) {
                $indent = $request->route('indent');
                if (! $indent instanceof Indent && $indent) {
                    $indent = Indent::query()->find($indent);
                }

                return $indent instanceof Indent
                    && app(ApprovalWorkflowService::class)->actorCanActOnIndent($indent, $user);
            }
        }

        $poApprovalPerms = [
            'purchase-order.approve', 'purchase-orders:approve',
            'purchase-order.reject', 'purchase-order.send-back',
            'purchase-order.view', 'purchase-orders:view',
        ];
        if (array_intersect($required, $poApprovalPerms) !== []) {
            if (in_array($routeName, ['purchase-orders.approve', 'purchase-orders.reject', 'purchase-orders.send-back', 'purchase-orders.show'], true)) {
                $po = $request->route('purchaseOrder');
                if (! $po instanceof PurchaseOrder && $po) {
                    $po = PurchaseOrder::query()->find($po);
                }

                return $po instanceof PurchaseOrder
                    && app(PurchaseOrderApprovalService::class)->actorCanActOnPo($po, $user);
            }
        }

        return false;
    }
}
