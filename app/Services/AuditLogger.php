<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;

/**
 * Writes an append-only history of important actions to audit_logs.
 *
 *   AuditLogger::log(AuditLogger::JOIN_CONFIRM, 'join_request', $id, ['section' => 'IT1X']);
 *
 * Called INSIDE the same database transaction as the change itself, so a
 * log entry exists if and only if the change really happened.
 */
final class AuditLogger
{
    // Action names (use these constants so spelling stays consistent).
    public const JOIN_REQUEST      = 'join.request';
    public const JOIN_CANCEL       = 'join.cancel';
    public const JOIN_CONFIRM      = 'join.confirm';
    public const JOIN_REJECT       = 'join.reject';
    public const ENROLLMENT_ADD    = 'enrollment.add';
    public const ENROLLMENT_REMOVE = 'enrollment.remove';
    public const OFFERING_CLAIM    = 'offering.claim';
    public const OFFERING_REASSIGN = 'offering.reassign';
    public const OFFERING_UNCLAIM  = 'offering.unclaim';
    public const SLOT_RELEASE      = 'slot.release';      // used by BE-2
    public const SLOT_OVERWRITE    = 'slot.overwrite';    // used by BE-2
    public const APPROVAL          = 'approval';          // used by BE-2 (reservations, petitions)
    public const ROLE_CHANGE       = 'user.roles';
    public const CREATE            = 'create';
    public const UPDATE            = 'update';
    public const DELETE            = 'delete';
    public const LOGIN             = 'auth.login';
    public const SETTING_CHANGE    = 'setting.update';
    // Scheduling engine (BE-2)
    public const SLOT_RELEASE_UNDO = 'slot.release_undo';
    public const SLOT_CHANGE       = 'slot.change';       // moved / online
    public const SLOT_CHANGE_UNDO  = 'slot.change_undo';
    public const OVERWRITE_UNDO    = 'slot.overwrite_undo';
    public const RESERVATION       = 'reservation.create';
    public const RESERVATION_STATE = 'reservation.status';
    public const QUEUE_JOIN        = 'queue.join';
    public const QUEUE_PROMOTE     = 'queue.promote';
    public const QUEUE_CANCEL      = 'queue.cancel';
    public const BLOCKED_DATE      = 'blocked_date';
    public const ATTENDANCE_ROOM   = 'attendance.room_used';
    public const ATTENDANCE_SCAN   = 'attendance.qr_scan';
    public const QR_RESET          = 'user.qr_reset';
    public const API_KEY_CREATE    = 'api_key.create';
    public const API_KEY_REVOKE    = 'api_key.revoke';
    public const PETITION          = 'petition';
    public const INTEGRATION       = 'integration';   // test email, calendar sync, holiday sync, imports/exports

    public static function log(string $action, string $entityType, ?int $entityId = null, array $details = [], ?int $actorId = null): void
    {
        Database::getInstance()->insert(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, details, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $actorId ?? Auth::id(),
                $action,
                $entityType,
                $entityId,
                $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
                $_SERVER['REMOTE_ADDR'] ?? null,
                substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255),
            ]
        );
    }
}
