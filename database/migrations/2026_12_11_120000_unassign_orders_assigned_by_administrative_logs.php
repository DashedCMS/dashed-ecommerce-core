<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Migrations\Migration;
use Dashed\DashedEcommerceCore\Support\Orders\OrderAssignment;

/**
 * Labels in bulk downloaden, track & trace en prioriteit wijzigen wezen de order toe aan wie dat deed (2 dec 2026 stond
 * Robin zo bij tientallen orders als inpakker). Dat telt niet meer (EXCLUDED_TAGS). Met
 * terugwerkende kracht: voor orders met zo'n log en zonder handmatige toewijzing wordt de toewijzing opnieuw
 * bepaald met de huidige regels (eerste medewerkerlog met een tag die wel telt), of leeggemaakt. Idempotent.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('dashed__orders', 'assigned_to_user_id') || ! Schema::hasTable('dashed__order_logs')) {
            return;
        }

        $productionTags = [
            'order.label.created', 'order.label.downloaded', 'order.label.deleted', 'order.label.requeued',
            'order.track-and-trace.created', 'order.t&t.send', 'order.priority.changed',
        ];
        $manualTags = ['order.assignment.taken-over', 'order.assignment.assigned', 'order.assignment.released'];
        $staff = [];
        $isStaff = function (int $userId) use (&$staff): bool {
            return $staff[$userId] ??= OrderAssignment::isStaff($userId);
        };

        DB::table('dashed__orders')
            ->whereNotNull('assigned_to_user_id')
            ->whereExists(fn ($q) => $q->from('dashed__order_logs')->whereColumn('dashed__order_logs.order_id', 'dashed__orders.id')->whereIn('tag', $productionTags))
            ->whereNotExists(fn ($q) => $q->from('dashed__order_logs')->whereColumn('dashed__order_logs.order_id', 'dashed__orders.id')->whereIn('tag', $manualTags))
            ->orderBy('id')
            ->select(['id', 'user_id', 'assigned_to_user_id'])
            ->chunk(200, function ($orders) use ($isStaff) {
                foreach ($orders as $order) {
                    $first = null;
                    $logs = DB::table('dashed__order_logs')
                        ->where('order_id', $order->id)
                        ->whereNull('deleted_at')
                        ->whereNotNull('user_id')
                        ->where(fn ($q) => $q->whereNull('is_system')->orWhere('is_system', 0))
                        ->whereNotIn('tag', OrderAssignment::EXCLUDED_TAGS)
                        ->orderBy('created_at')
                        ->orderBy('id')
                        ->get(['user_id', 'created_at']);

                    foreach ($logs as $log) {
                        $userId = (int) $log->user_id;
                        if (($order->user_id === null || (int) $order->user_id !== $userId) && $isStaff($userId)) {
                            $first = $log;

                            break;
                        }
                    }

                    if ($first && (int) $first->user_id === (int) $order->assigned_to_user_id) {
                        continue;
                    }

                    DB::table('dashed__orders')->where('id', $order->id)->update([
                        'assigned_to_user_id' => $first ? (int) $first->user_id : null,
                        'assigned_at' => $first?->created_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
    }
};
