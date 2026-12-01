<?php

use Eminos\StatamicFieldItemRelationship\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/** Asset IDs of a list of Asset objects. */
function assetIds(iterable $assets): array
{
    return collect($assets)->map->id()->values()->all();
}
