<?php

namespace Illuminate\JsonSchema\Rules;

use Illuminate\Contracts\Validation\ImplicitRule;
use Illuminate\Contracts\Validation\ValidationRule;

if (interface_exists(ValidationRule::class)) {
    abstract class CompatImplicitValidationRule extends CompatValidationRule
    {
        public $implicit = true;
    }
} else {
    abstract class CompatImplicitValidationRule extends CompatValidationRule implements ImplicitRule
    {
        public $implicit = true;
    }
}
