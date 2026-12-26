<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Services\AdminRuntimeSettings;
use App\Services\Metrics\PresenceTracker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TASK-253 — System Activity: the admin_audit_logs viewer (filter by action,
 * date and target) plus a live health panel (database, Redis, queue depth,
 * failed jobs, disk). The page renders the current audit page; the health
 * block is a JSON endpoint the client polls at the charts cadence so stale
 * numbers never masquerade as live ones.
 */
class SystemActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $action = trim((string) $request->query('action', ''));
        $target = trim((string) $request->query('target', ''));
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

        $query = AdminAuditLog::query()->with('owner')->latest('id');

        if ($action !== '') {
            $query->where('action', 'like', $action.'%');
        }

        if ($target !== '') {
            $query->where(function (Builder $inner) use ($target) {
                $inner->where('target_type', 'like', '%'.$target.'%')
                    ->orWhere('target_id', is_numeric($target) ? (int) $target : -1);
            });
        }

        if ($from !== '') {
            $query->where('created_at', '>=', $from);
        }

        if ($to !== '') {
            $query->where('created_at', '<=', $to.' 23:59:59');
        }

        $page = $query->paginate(30)->withQueryString();

        return Inertia::render('Admin/SystemActivity', [
            'title' => 'System Activity',
            'logs' => $page->getCollection()->map(fn (AdminAuditLog $l): array => [
                'id' => $l->id,
                'action' => $l->action,
                'owner' => $l->owner?->name,
                'target' => $l->target_type
                    ? class_basename($l->target_type).' '.($l->target_id ?? '?')
                    : ($l->target_id !== null ? (string) $l->target_id : null),
                'metadata' => $l->metadata,
                'ip' => $l->ip,
                'created_at' => $l->created_at?->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'prev' => $page->previousPageUrl(),
                'next' => $page->nextPageUrl(),
            ],
            'filters' => ['action' => $action, 'target' => $target, 'from' => $from, 'to' => $to],
            'actions' => AdminAuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'poll' => AdminRuntimeSettings::poll()['activity'],
        ]);
    }

    public function health(PresenceTracker $presence): JsonResponse
    {
        $db = true;
        $redis = true;

        try {
            DB::selectOne('select 1');
        } catch (\Throwable) {
            $db = false;
        }

        try {
            $redis = Redis::ping() == 'PONG';
        } catch (\Throwable) {
            $redis = false;
        }

        $root = (string) base_path();
        $total = @disk_total_space($root) ?: 0;
        $free = @disk_free_space($root) ?: 0;

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'checks' => [
                'database' => $db,
                'redis' => $redis,
            ],
            'queue' => [
                'pending' => $db ? (int) DB::table('jobs')->count() : null,
                'failed_last_24h' => $db ? (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count() : null,
                'failed_total' => $db ? (int) DB::table('failed_jobs')->count() : null,
            ],
            'disk' => [
                'total_bytes' => $total,
                'free_bytes' => $free,
                'used_percent' => $total > 0 ? round(($total - $free) / $total * 100, 1) : null,
            ],
            'presence' => [
                'online' => $redis ? $presence->online() : null,
                'online_timeout_seconds' => AdminRuntimeSettings::onlineTimeout(),
            ],
        ]);
    }
}
