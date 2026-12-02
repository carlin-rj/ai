<?php

namespace Illuminate\JsonSchema\Rules;

use Closure;

if (interface_exists(\Illuminate\Contracts\Validation\ValidationRule::class)) {
    abstract class CompatValidationRule implements \Illuminate\Contracts\Validation\ValidationRule
    {
    }
} else {
    abstract class CompatValidationRule implements \Illuminate\Contracts\Validation\Rule
    {
        protected ?string $compatMessage = null;

        /**
         * Run the validation rule.
         *
         * @param  Closure(string, ?string=): object  $fail
         */
        abstract public function validate(string $attribute, mixed $value, Closure $fail): void;

        /**
         * Determine if the validation rule passes on Laravel 8-9.
         */
        public function passes($attribute, $value): bool
        {
            $failed = false;
            $this->compatMessage = null;
            $messageRef = &$this->compatMessage;
            $attrName = str_replace('_', ' ', (string) $attribute);

            $fail = static function (string $translationKey, array $replace = []) use (&$failed, &$messageRef, $attrName): object {
                $failed = true;
                $merged = array_merge(['attribute' => $attrName], $replace);
                $translated = function_exists('trans') ? trans($translationKey, $merged) : $translationKey;
                $messageRef = is_string($translated) ? $translated : $translationKey;

                return new class($translationKey, $attrName, $replace, $messageRef)
                {
                    public function __construct(
                        private string $key,
                        private string $attrName,
                        private array $replace,
                        private ?string &$messageRef,
                    ) {}

                    public function translate(array $replace = [], ?string $locale = null): static
                    {
                        $merged = array_merge(['attribute' => $this->attrName], $this->replace, $replace);
                        $translated = function_exists('trans') ? trans($this->key, $merged, $locale) : $this->key;
                        $this->messageRef = is_string($translated) ? $translated : $this->key;

                        return $this;
                    }
                };
            };

            $this->validate((string) $attribute, $value, $fail);

            return ! $failed;
        }

        /**
         * Get the validation error message on Laravel 8-9.
         */
        public function message(): string
        {
            return $this->compatMessage ?? 'The :attribute is invalid.';
        }
    }
}
