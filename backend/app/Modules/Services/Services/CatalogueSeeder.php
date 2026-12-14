<?php

declare(strict_types=1);

namespace App\Modules\Services\Services;

use App\Modules\Forms\Services\FormAuthoringService;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the PROPOSED starting catalogue for Sudan (D5-03). Everything is created as a DRAFT: the three request types
 * and five fulfilment services are inactive, and every form is an unpublished draft v1, so nothing reaches customers
 * until staff review, publish and activate it (O24, O28). Idempotent and non-destructive: it only creates what is
 * missing and never touches anything that already exists.
 *
 * Field sets are derived from the Flutter client's SAMPLE rules (docs/api_readiness_report.md): origin, destination and
 * goods for every request; factory and invoice data for customs clearance; documents per service. Prices, fees and
 * currencies are deliberately absent: answers are never authority for money (O12).
 */
final class CatalogueSeeder
{
    public function __construct(private readonly FormAuthoringService $forms)
    {
    }

    /** @return array{services: int, forms: int} how many rows were created */
    public function sync(string $country = 'SD'): array
    {
        $created = ['services' => 0, 'forms' => 0];
        $country = strtoupper($country);
        if (! DB::table('countries')->where('code', $country)->exists()) {
            return $created;
        }

        foreach ($this->catalogue() as $i => $def) {
            $definitionId = DB::table('form_definitions')->where('key', $def['form'])->value('id');
            if ($definitionId === null) {
                $definitionId = $this->forms->createDefinition(['key' => $def['form'], 'name' => $def['name']], $this->forms_content($def['form']), null)['definition_id'];
                $created['forms']++;
            }

            $serviceId = DB::table('services')->where('key', $def['key'])->where('country_code', $country)->value('id');
            if ($serviceId === null) {
                $serviceId = DB::table('services')->insertGetId([
                    'key' => $def['key'], 'kind' => $def['kind'], 'country_code' => $country, 'name' => json_encode($def['name'], JSON_UNESCAPED_UNICODE),
                    'description' => null, 'status' => 'draft', 'sort' => ($i + 1) * 10, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $created['services']++;
                DB::table('service_form_bindings')->insert(['service_id' => $serviceId, 'form_definition_id' => $definitionId, 'created_at' => now(), 'updated_at' => now()]);
                foreach ($def['paths'] ?? [] as $path => $mode) {
                    DB::table('service_entry_paths')->insert(['service_id' => $serviceId, 'entry_path' => $path, 'mode' => $mode, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        return $created;
    }

    /** @return list<array<string, mixed>> */
    private function catalogue(): array
    {
        $derived = ['new_importer' => 'derived'];

        return [
            ['key' => 'import_new_importer', 'kind' => 'request_type', 'form' => 'import-new-importer', 'name' => $this->t('New importer – product not purchased yet', 'مستورد جديد – لم يتم شراء المنتج بعد')],
            ['key' => 'import_already_shipped', 'kind' => 'request_type', 'form' => 'import-already-shipped', 'name' => $this->t('Already shipped – not arrived yet', 'تم الشحن – لم تصل الشحنة بعد')],
            ['key' => 'import_already_purchased', 'kind' => 'request_type', 'form' => 'import-already-purchased', 'name' => $this->t('Already purchased – select required services', 'تم الشراء – اختيار الخدمات المطلوبة')],
            ['key' => 'sea_freight', 'kind' => 'fulfilment_service', 'form' => 'service-sea-freight', 'name' => $this->t('Sea freight', 'الشحن البحري'),
                'paths' => $derived + ['already_shipped' => 'not_available', 'already_purchased' => 'selectable']],
            ['key' => 'customs_clearance', 'kind' => 'fulfilment_service', 'form' => 'service-customs-clearance', 'name' => $this->t('Customs clearance', 'التخليص الجمركي'),
                'paths' => $derived + ['already_shipped' => 'selectable', 'already_purchased' => 'selectable']],
            ['key' => 'inland_transport', 'kind' => 'fulfilment_service', 'form' => 'service-inland-transport', 'name' => $this->t('Inland transport', 'النقل الداخلي'),
                'paths' => $derived + ['already_shipped' => 'selectable', 'already_purchased' => 'selectable']],
            ['key' => 'shipment_insurance', 'kind' => 'fulfilment_service', 'form' => 'service-shipment-insurance', 'name' => $this->t('Shipment insurance', 'التأمين على الشحنة'),
                'paths' => $derived + ['already_shipped' => 'selectable', 'already_purchased' => 'selectable']],
            ['key' => 'shipment_follow_up', 'kind' => 'fulfilment_service', 'form' => 'service-shipment-follow-up', 'name' => $this->t('Shipment follow-up', 'متابعة الشحنة'),
                'paths' => $derived + ['already_shipped' => 'selectable', 'already_purchased' => 'not_available']],
        ];
    }

    /** @return array<string, mixed> */
    private function forms_content(string $form): array
    {
        return match ($form) {
            'import-new-importer' => $this->one('product', $this->t('Product', 'المنتج'), [
                $this->f('product_name', 'text', 'Product name', 'اسم المنتج', true, ['max_length' => 200]),
                $this->f('product_description', 'textarea', 'Product specifications', 'مواصفات المنتج', true),
                $this->f('quantity', 'number', 'Quantity', 'الكمية', true, ['min' => 1, 'decimals' => 0]),
                $this->f('delivery_city', 'text', 'Delivery city in Sudan', 'مدينة التسليم في السودان', true, ['max_length' => 100]),
                $this->file('specification_files', 'Specification files', 'ملفات المواصفات', 'product_specification', 0, 5),
            ]),
            'import-already-shipped' => $this->one('shipment', $this->t('Shipment', 'الشحنة'), [
                $this->f('goods_description', 'textarea', 'Goods description', 'وصف البضاعة', true),
                $this->f('bl_number', 'text', 'Bill of Lading number', 'رقم بوليصة الشحن', true, ['max_length' => 60]),
                $this->f('port_of_loading', 'text', 'Port of loading', 'ميناء الشحن', false, ['max_length' => 100]),
                $this->f('port_of_discharge', 'text', 'Port of discharge', 'ميناء التفريغ', false, ['max_length' => 100]),
                $this->f('expected_arrival', 'date', 'Expected arrival date', 'تاريخ الوصول المتوقع', false, ['min' => 'today']),
                $this->file('bill_of_lading', 'Bill of Lading', 'بوليصة الشحن', 'bill_of_lading', 1, 1),
            ]),
            'import-already-purchased' => $this->one('goods', $this->t('Goods', 'البضاعة'), [
                $this->f('goods_description', 'textarea', 'Goods description', 'وصف البضاعة', true),
                $this->f('origin_country', 'country', 'Country of origin', 'بلد المنشأ', true),
                $this->f('destination', 'text', 'Destination', 'وجهة التسليم', true, ['max_length' => 150]),
            ]),
            'service-sea-freight' => $this->one('shipping', $this->t('Sea freight', 'الشحن البحري'), [
                $this->select('container_type', 'Container type', 'نوع الحاوية', true, ['20ft' => ['20 ft', '20 قدم'], '40ft' => ['40 ft', '40 قدم'], '40hc' => ['40 ft high cube', '40 قدم عالية'], 'lcl' => ['Less than container load', 'شحنة جزئية']]),
                $this->f('cargo_weight_kg', 'number', 'Cargo weight (kg)', 'وزن البضاعة (كجم)', true, ['min' => 0.01, 'decimals' => 2]),
                $this->f('port_of_loading', 'text', 'Port of loading', 'ميناء الشحن', false, ['max_length' => 100]),
                $this->f('port_of_discharge', 'text', 'Port of discharge', 'ميناء التفريغ', true, ['max_length' => 100]),
            ]),
            'service-customs-clearance' => $this->one('clearance', $this->t('Customs clearance', 'التخليص الجمركي'), [
                $this->f('hs_code', 'text', 'HS code', 'الرمز الجمركي', true, ['pattern' => '^[0-9]{6,10}$', 'max_length' => 10]),
                $this->f('factory_name', 'text', 'Factory name', 'اسم المصنع', true, ['max_length' => 150]),
                $this->f('invoice_number', 'text', 'Invoice number', 'رقم الفاتورة', true, ['max_length' => 60]),
                $this->file('commercial_invoice', 'Commercial invoice', 'الفاتورة التجارية', 'commercial_invoice', 1, 3),
                $this->file('packing_list', 'Packing list', 'قائمة التعبئة', 'packing_list', 0, 3),
            ]),
            'service-inland-transport' => $this->one('route', $this->t('Route', 'المسار'), [
                $this->f('pickup_location', 'text', 'Pickup location', 'موقع الاستلام', true, ['max_length' => 150]),
                $this->f('delivery_location', 'text', 'Delivery location', 'موقع التسليم', true, ['max_length' => 150]),
                $this->select('cargo_type', 'Cargo type', 'نوع الحمولة', true, ['general' => ['General', 'عامة'], 'refrigerated' => ['Refrigerated', 'مبردة'], 'hazardous' => ['Hazardous', 'خطرة']]),
                $this->f('hazard_class', 'text', 'Hazard class', 'فئة الخطورة', false, ['max_length' => 20]),
                $this->f('requested_date', 'date', 'Requested pickup date', 'تاريخ الاستلام المطلوب', false, ['min' => 'today']),
            ], [
                ['target' => 'field:hazard_class', 'effect' => 'show', 'expression' => ['op' => 'eq', 'left' => ['field' => 'cargo_type'], 'right' => 'hazardous']],
                ['target' => 'field:hazard_class', 'effect' => 'require', 'expression' => ['op' => 'eq', 'left' => ['field' => 'cargo_type'], 'right' => 'hazardous']],
            ]),
            'service-shipment-insurance' => $this->one('insurance', $this->t('Insurance', 'التأمين'), [
                $this->f('insured_party_name', 'text', 'Insured party name', 'اسم المؤمَّن له', true, ['max_length' => 150]),
                $this->f('insured_goods_description', 'textarea', 'Insured goods', 'البضاعة المؤمَّن عليها', true),
                $this->file('insurance_documents', 'Supporting documents', 'المستندات الداعمة', 'insurance_document', 1, 3),
            ]),
            'service-shipment-follow-up' => $this->one('follow_up', $this->t('Follow-up', 'المتابعة'), [
                $this->f('bl_number', 'text', 'Bill of Lading number', 'رقم بوليصة الشحن', true, ['max_length' => 60]),
                $this->f('follow_up_notes', 'textarea', 'Notes', 'ملاحظات', false),
            ]),
        };
    }

    /** @return array{en: string, ar: string} */
    private function t(string $en, string $ar): array
    {
        return ['en' => $en, 'ar' => $ar];
    }

    /** @return array<string, mixed> */
    private function one(string $key, array $title, array $fields, array $conditions = []): array
    {
        return ['sections' => [['key' => $key, 'title' => $title, 'fields' => $fields]], 'conditions' => $conditions];
    }

    /** @return array<string, mixed> */
    private function f(string $key, string $type, string $en, string $ar, bool $required, array $validation = []): array
    {
        return ['key' => $key, 'type' => $type, 'label' => $this->t($en, $ar), 'required' => $required, 'validation' => $validation];
    }

    /** @param array<string, array{0: string, 1: string}> $options */
    private function select(string $key, string $en, string $ar, bool $required, array $options): array
    {
        return $this->f($key, 'select', $en, $ar, $required) + ['options' => array_map(
            fn ($value, $l): array => ['value' => $value, 'label' => $this->t($l[0], $l[1])],
            array_keys($options),
            array_values($options),
        )];
    }

    /** @return array<string, mixed> */
    private function file(string $key, string $en, string $ar, string $docType, int $min, int $max): array
    {
        return $this->f($key, 'file', $en, $ar, false) + ['file_requirement' => [
            'document_type' => $docType, 'min' => $min, 'max' => $max, 'max_size_kb' => 10240, 'mimes' => ['application/pdf', 'image/png', 'image/jpeg'],
        ]];
    }
}
