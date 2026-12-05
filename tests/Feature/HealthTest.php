<?php

use function Pest\Laravel\get;

it('répond sur la route de santé', function () {
    get('/up')->assertOk();
});
