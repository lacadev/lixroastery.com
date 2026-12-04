<?php

/**
 * DTO mốc hành trình vận chuyển chuẩn hoá.
 *
 * Trạng thái chuẩn: `created|picked|in_transit|delivered|failed|returned|cancelled`.
 *
 * @package LacaDevClientChild
 */

if (!defined('ABSPATH')) {
    exit;
}

final class LixTrackingEvent
{
    public const STATUS_CREATED = 'created';
    public const STATUS_PICKED = 'picked';
    public const STATUS_IN_TRANSIT = 'in_transit';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RETURNED = 'returned';
    public const STATUS_CANCELLED = 'cancelled';

    public string $tracking_no;
    public string $status;
    public int $occurred_at;
    public string $description;
    public string $raw_status;

    public function __construct(
        string $tracking_no,
        string $status,
        int $occurred_at,
        string $description,
        string $raw_status
    ) {
        $this->tracking_no = $tracking_no;
        $this->status = $status;
        $this->occurred_at = $occurred_at > 0 ? $occurred_at : time();
        $this->description = $description;
        $this->raw_status = $raw_status;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tracking_no' => $this->tracking_no,
            'status'      => $this->status,
            'occurred_at' => $this->occurred_at,
            'description' => $this->description,
            'raw_status'  => $this->raw_status,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['tracking_no'] ?? ''),
            (string) ($data['status'] ?? self::STATUS_CREATED),
            (int) ($data['occurred_at'] ?? 0),
            (string) ($data['description'] ?? ''),
            (string) ($data['raw_status'] ?? '')
        );
    }
}
