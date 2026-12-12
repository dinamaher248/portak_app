<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Forms\Services\FormAuthoringService;
use App\Modules\Services\Services\ServiceCatalogue;

/** A small but representative form: conditions, a restricted field, options, a file field. */
trait BuildsForms
{
    /** @return array<string, mixed> */
    protected function formContent(): array
    {
        $t = fn (string $en, string $ar = 'نص'): array => ['en' => $en, 'ar' => $ar];

        return [
            'sections' => [
                ['key' => 'main', 'title' => $t('Main'), 'fields' => [
                    ['key' => 'name', 'type' => 'text', 'label' => $t('Name'), 'required' => true, 'validation' => ['max_length' => 20]],
                    ['key' => 'kind', 'type' => 'select', 'label' => $t('Kind'), 'required' => true, 'options' => [
                        ['value' => 'a', 'label' => $t('A')], ['value' => 'b', 'label' => $t('B')], ['value' => 'old', 'label' => $t('Old'), 'active' => false],
                    ]],
                    ['key' => 'detail', 'type' => 'text', 'label' => $t('Detail'), 'required' => false],
                    ['key' => 'qty', 'type' => 'number', 'label' => $t('Qty'), 'required' => false, 'validation' => ['min' => 1, 'max' => 100, 'decimals' => 1]],
                    ['key' => 'tax_id', 'type' => 'text', 'label' => $t('Tax id'), 'required' => false, 'sensitivity' => 'restricted'],
                    ['key' => 'attach', 'type' => 'file', 'label' => $t('Attachment'), 'required' => false, 'file_requirement' => [
                        'document_type' => 'probe_doc', 'min' => 0, 'max' => 2, 'max_size_kb' => 100, 'mimes' => ['application/pdf', 'image/png'],
                    ]],
                ]],
                ['key' => 'extra', 'title' => $t('Extra'), 'fields' => [
                    ['key' => 'note', 'type' => 'textarea', 'label' => $t('Note'), 'required' => true],
                ]],
            ],
            'conditions' => [
                ['target' => 'field:detail', 'effect' => 'show', 'expression' => ['op' => 'eq', 'left' => ['field' => 'kind'], 'right' => 'b']],
                ['target' => 'field:detail', 'effect' => 'require', 'expression' => ['op' => 'eq', 'left' => ['field' => 'kind'], 'right' => 'b']],
                ['target' => 'section:extra', 'effect' => 'hide', 'expression' => ['op' => 'filled', 'left' => ['field' => 'qty']]],
                ['target' => 'field:attach', 'effect' => 'require', 'expression' => ['op' => 'gt', 'left' => ['field' => 'qty'], 'right' => 50]],
            ],
        ];
    }

    /** Creates, publishes and activates a service backed by a published form. @return array{service: string, version: int, definition: int} */
    protected function publishedService(string $key = 'probe_service', ?array $content = null, int $actor = 1): array
    {
        $forms = app(FormAuthoringService::class);
        $created = $forms->createDefinition(['key' => 'probe-'.str_replace('_', '-', $key), 'name' => ['en' => 'Probe', 'ar' => 'تجربة']], $content ?? $this->formContent(), $actor);
        $forms->publish($created['version_id'], $actor);

        $catalogue = app(ServiceCatalogue::class);
        $serviceId = $catalogue->create(['key' => $key, 'kind' => 'fulfilment_service', 'country' => 'SD', 'name' => ['en' => 'Probe', 'ar' => 'تجربة']], $actor);
        $catalogue->bindForm($serviceId, $created['definition_id'], $actor);
        $catalogue->setStatus($serviceId, 'active', $actor);

        return ['service' => $key, 'version' => 1, 'definition' => $created['definition_id'], 'service_id' => $serviceId, 'version_id' => $created['version_id']];
    }
}
