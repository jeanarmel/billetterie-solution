<?php

use Illuminate\Support\Facades\Gate;

use function Pest\Laravel\getJson;

beforeEach(fn () => Gate::define('viewApiDocs', fn ($user = null) => true));

it('documente le catalogue, ses filtres et ses erreurs au format du contrat', function () {
    $doc = getJson('/docs/api.json')->assertOk()->json();

    $list = $doc['paths']['/v1/events']['get'];
    expect(collect($list['parameters'])->pluck('name'))
        ->toContain('filter[city]', 'filter[category]', 'filter[price_max]', 'filter[available]', 'q', 'sort', 'per_page')
        ->and($list['responses']['422']['content'])->toHaveKey('application/problem+json')
        ->and($doc['paths']['/v1/events/{event}']['get']['responses']['404']['content'])->toHaveKey('application/problem+json');
});
