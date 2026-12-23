<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

/**
 * The kinds of input a playground offers for a prop.
 */
enum PropType: string
{
    /** One of a declared list of options. */
    case Select = 'select';

    /** On or off. */
    case Boolean = 'boolean';

    /** Short text, escaped wherever it is shown. */
    case Text = 'text';
}
