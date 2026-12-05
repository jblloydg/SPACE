<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Services\ReservationService;

/**
 * GET /api/v1/approvals — one inbox of things waiting for MY decision
 * (computed, not a separate table):
 *   Program Head / admin: room requests that need approval, petitions that reached
 *                         their threshold (open them), petition claims to confirm
 *   anyone:               new requests on slots I hold through an overwrite (Scheduled)
 */
final class ApprovalController extends Controller
{
    public function index(): void
    {
        $user = $this->user();
        $db = Database::getInstance();
        $out = ['reservations' => [], 'overwrite_requests' => [], 'petitions_to_open' => [], 'petition_claims' => []];

        [$pending] = ReservationService::list($user, ['pending_approval' => '1', 'per_page' => 100]);
        foreach ($pending as $r) {
            $out[$r['on_overwrite_id'] === null ? 'reservations' : 'overwrite_requests'][] = $r;
        }
        if (!$user->can('reservations.approve')) {
            $out['reservations'] = [];
        }
        if ($user->can('petitions.manage')) {
            $out['petitions_to_open'] = $db->fetchAll(
                "SELECT p.id, sub.code AS subject_code, p.min_required, (SELECT COUNT(*) FROM petition_signatures s WHERE s.petition_id = p.id) AS signatures
                   FROM petitions p JOIN subjects sub ON sub.id = p.subject_id WHERE p.status = 'THRESHOLD_REACHED'"
            );
            $out['petition_claims'] = $db->fetchAll(
                "SELECT p.id, sub.code AS subject_code, p.claimed_by, CONCAT(u.first_name, ' ', u.last_name) AS teacher
                   FROM petitions p JOIN subjects sub ON sub.id = p.subject_id JOIN users u ON u.id = p.claimed_by
                  WHERE p.status = 'OPENED' AND p.claimed_by IS NOT NULL"
            );
        }
        $this->json($out, 200, ['total' => array_sum(array_map('count', $out))]);
    }
}
