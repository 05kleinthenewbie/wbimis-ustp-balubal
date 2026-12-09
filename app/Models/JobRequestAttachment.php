<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $job_request_id
 * @property int|null $job_request_log_id
 * @property int|null $technical_report_id
 * @property int $uploaded_by_id
 * @property string $original_name
 * @property string $file_path
 * @property string|null $mime_type
 * @property int $file_size
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class JobRequestAttachment extends Model
{
    protected $fillable = [
        'job_request_id',
        'job_request_log_id',
        'technical_report_id',
        'uploaded_by_id',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    /**
     * Parent job request.
     *
     * @return BelongsTo<JobRequest, $this>
     */
    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class, 'job_request_id');
    }

    /**
     * Linked technical service log entry, if uploaded during servicing.
     *
     * @return BelongsTo<JobRequestLog, $this>
     */
    public function jobRequestLog(): BelongsTo
    {
        return $this->belongsTo(JobRequestLog::class, 'job_request_log_id');
    }

    /**
     * Linked technical report, if uploaded with a repair report.
     *
     * @return BelongsTo<TechnicalReport, $this>
     */
    public function technicalReport(): BelongsTo
    {
        return $this->belongsTo(TechnicalReport::class, 'technical_report_id');
    }

    /**
     * User who uploaded this attachment.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }
}
