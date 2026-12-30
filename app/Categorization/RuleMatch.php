<?php

namespace App\Categorization;

use App\Enums\RuleMatchStatus;

final readonly class RuleMatch
{
    public function __construct(public RuleMatchStatus $status, public ?int $otherRuleId = null) {}
}
