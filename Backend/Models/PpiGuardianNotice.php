<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ang guardian notice record — message, delivery state, at timestamps.
 *
 * Para saan: para may visibility ang staff kung naipadala na ba ang notice.
 */
class PpiGuardianNotice extends Model
{
    protected $guarded = ['id'];
}
