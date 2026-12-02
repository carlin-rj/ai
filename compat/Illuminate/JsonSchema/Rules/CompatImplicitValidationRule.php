<?php

namespace Illuminate\JsonSchema\Rules;

if (interface_exists(\Illuminate\Contracts\Validation\ValidationRule::class)) {
    abstract class CompatImplicitValidationRule extends CompatValidationRule
    {
        public $implicit = true;
    }
} else {
    abstract class CompatImplicitValidationRule extends CompatValidationRule implements \Illuminate\Contracts\Validation\ImplicitRule
    {
        public $implicit = true;
    }
}
