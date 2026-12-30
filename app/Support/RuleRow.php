<?php

namespace App\Support;

use App\Models\CategorizationRule;

/** A rule as the admin pages show it. The caller eager-loads `category`, `account` and `beneficiaryUser`. */
final class RuleRow
{
    /** @return array<string, mixed> */
    public static function from(CategorizationRule $rule): array
    {
        return [
            'id' => $rule->id,
            'field' => $rule->field->value,
            'operator' => $rule->operator->value,
            'pattern' => $rule->pattern,
            'account_name' => $rule->account?->name,
            'direction' => $rule->direction?->value,
            'amount_min_huf_minor' => $rule->amount_min_huf_minor,
            'amount_max_huf_minor' => $rule->amount_max_huf_minor,
            'category_name' => $rule->category->name,
            'beneficiary' => $rule->beneficiary?->value,
            'beneficiary_user_name' => $rule->beneficiaryUser?->name,
            'hides' => $rule->hides,
        ];
    }
}
