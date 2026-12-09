<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostAnalyticsSnapshot extends Model
{
    protected $fillable = [
        'post_target_id',
        'captured_on',
        'impressions',
        'reach',
        'reactions',
        'comments',
        'shares',
        'clicks',
        'video_views',
    ];

    protected function casts(): array
    {
        return [
            'impressions' => 'integer',
            'reach' => 'integer',
            'reactions' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'clicks' => 'integer',
            'video_views' => 'integer',
        ];
    }
}
