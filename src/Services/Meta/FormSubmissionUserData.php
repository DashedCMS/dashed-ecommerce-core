<?php

namespace Dashed\DashedEcommerceCore\Services\Meta;

use Dashed\DashedForms\Models\Form;
use Dashed\DashedForms\Models\FormInputField;

/**
 * Leest uit een verstuurd dashed-forms-formulier wat Meta helpt de bezoeker
 * te herkennen: telefoon en naam, plus of het een nieuwsbriefinschrijving is
 * (die gaat als Subscribe, niet als Contact). Velden worden herkend aan hun
 * label in elke taal; de inhoud van berichten of bestanden komt hier nooit.
 */
class FormSubmissionUserData
{
    protected const PHONE = '/telefoon|phone|rufnummer|mobiel|mobile|gsm|handy/i';

    protected const FIRST_NAME = '/^(voornaam|first ?name|vorname|prenom|prénom)$/i';

    protected const LAST_NAME = '/^(achternaam|last ?name|surname|nachname|nom)$/i';

    protected const FULL_NAME = '/^((je|jouw|uw|volledige) ?naam|naam|(your |full )?name|(ihr |vollständiger )?name)$/i';

    /**
     * @return array{phone?: string, name?: string, first_name?: string, last_name?: string}
     */
    public static function fromFormInput(int $formInputId): array
    {
        $values = [];

        $fields = FormInputField::query()
            ->where('form_input_id', $formInputId)
            ->with('formField')
            ->get();

        foreach ($fields as $inputField) {
            $field = $inputField->formField;
            $value = is_string($inputField->value) ? trim($inputField->value) : '';
            if (! $field || $value === '' || mb_strlen($value) > 200) {
                continue;
            }

            $key = static::kind((string) ($field->input_type ?? ''), static::labels($field->getAttributes()['name'] ?? null));
            if ($key !== null && ! isset($values[$key])) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /** Een formulier dat inschrijft op een nieuwsbrieflijst. */
    public static function isNewsletter(?Form $form): bool
    {
        if (! $form) {
            return false;
        }

        $apis = $form->getAttributes()['apis'] ?? null;
        $apis = is_string($apis) ? $apis : json_encode($apis);
        if (is_string($apis) && stripos($apis, 'Newsletter') !== false) {
            return true;
        }

        return (bool) preg_match('/nieuwsbrief|newsletter/i', implode(' ', static::labels($form->getAttributes()['name'] ?? null)));
    }

    /** @param  array<int, string>  $labels */
    public static function kind(string $inputType, array $labels): ?string
    {
        if (strtolower($inputType) === 'tel') {
            return 'phone';
        }

        foreach ($labels as $label) {
            $label = mb_strtolower(trim($label));
            if (preg_match(self::PHONE, $label)) {
                return 'phone';
            }
            if (preg_match(self::FIRST_NAME, $label)) {
                return 'first_name';
            }
            if (preg_match(self::LAST_NAME, $label)) {
                return 'last_name';
            }
            if (preg_match(self::FULL_NAME, $label)) {
                return 'name';
            }
        }

        return null;
    }

    /** @return array<int, string> alle vertalingen van een label */
    protected static function labels(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [$raw];
        }

        return array_values(array_filter((array) $raw, 'is_string'));
    }
}
