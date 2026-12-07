<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StoreOrderRequest extends FormRequest
{
    /** L'en-tête est vérifié avant même la validation du corps. */
    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key');

        if (! is_string($key) || $key === '' || strlen($key) > 100) {
            throw new HttpException(400, 'L\'en-tête Idempotency-Key est obligatoire (100 caractères maximum).');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $quantity = max(1, min(6, $this->integer('quantity')));

        return [
            'ticket_category_id' => ['required', 'integer', 'exists:ticket_categories,id'],
            'quantity' => ['required', 'integer', 'between:1,6'],
            'holders' => ['required', 'array', "size:{$quantity}"],
            'holders.*' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['holders.size' => 'Il faut un nom de porteur par billet.'];
    }

    public function idempotencyKey(): string
    {
        return (string) $this->header('Idempotency-Key');
    }

    /** Empreinte du corps : une même clé ne peut pas servir à une autre commande. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            $this->integer('ticket_category_id'), $this->integer('quantity'), array_values($this->input('holders', [])),
        ], JSON_THROW_ON_ERROR));
    }
}
