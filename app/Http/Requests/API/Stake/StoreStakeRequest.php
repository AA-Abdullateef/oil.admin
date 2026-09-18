<?php

namespace App\Http\Requests\API\Stake;

use Illuminate\Foundation\Http\FormRequest;

class StoreStakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasPermission('stake_assets');
    }

    public function rules(): array
    {
        return [
            // All asset types may be staked, per product decision —
            // unlike deposits/withdrawals/trades this is not restricted
            // to currency/crypto assets.
            'asset_id' => ['required', 'uuid', 'exists:assets,id'],
            'amount'   => ['required', 'numeric', 'min:0.00000001'],
        ];
    }
}
