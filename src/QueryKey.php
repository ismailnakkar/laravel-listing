<?php

declare(strict_types=1);

namespace Listing;

/** @internal The query keys the listing reads itself: no filter key may be one, or nest under one. */
enum QueryKey: string
{
    case sort = 'sort';
    case page = 'page';
    case cursor = 'cursor';
}
