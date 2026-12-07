<?php

namespace App\Http\Requests\Lab;

use Illuminate\Foundation\Http\FormRequest;

class SearchTicketsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // 3 caractères : taille minimale d'un mot indexé par le FULLTEXT d'InnoDB
            'holder' => ['required', 'string', 'min:3', 'max:100'],
        ];
    }

    /**
     * Expression booléenne FULLTEXT : chaque mot obligatoire, cherché par préfixe.
     * « dupont mar » → « +dupont* +mar* ». Les opérateurs saisis sont neutralisés.
     */
    public function fullTextQuery(): string
    {
        $words = preg_split('/[^\pL\pN]+/u', (string) $this->validated('holder'), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return collect($words)
            ->filter(fn (string $word) => mb_strlen($word) >= 3)
            ->map(fn (string $word) => "+{$word}*")
            ->implode(' ');
    }
}
