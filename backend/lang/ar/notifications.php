<?php

return [
    'types' => [
        'quote_issued' => ['title' => 'عرض السعر جاهز', 'body' => 'عرض السعر :reference في انتظار قرارك.'],
        'shipment_status_changed' => ['title' => 'تحديث الشحنة', 'body' => 'تغيرت حالة الشحنة :tracking_number.'],
        'request_info_needed' => ['title' => 'مطلوب معلومات إضافية', 'body' => 'يحتاج الطلب :reference إلى معلومات إضافية منك.'],
        'transport_offer_received' => ['title' => 'مهمة نقل جديدة', 'body' => 'عُرضت الشحنة :tracking_number على شركتك.'],
        'transport_trip_assigned' => ['title' => 'رحلة جديدة', 'body' => 'تم تعيينك لرحلة الشحنة :tracking_number. يرجى القبول أو الرفض.'],
        'transport_trip_rejected' => ['title' => 'رفض السائق الرحلة', 'body' => 'رفض السائق رحلة الشحنة :tracking_number. عيّن سائقاً آخر.'],
        'clearance_case_assigned' => ['title' => 'ملف تخليص جديد', 'body' => 'تم تعيين الشحنة :tracking_number لمكتبك للتخليص الجمركي.'],
        'clearance_documents_needed' => ['title' => 'مطلوب مستندات', 'body' => 'تحتاج الشحنة :tracking_number إلى مستندات جمركية منك.'],
        'clearance_duties_assessed' => ['title' => 'تم تقدير الرسوم الجمركية', 'body' => 'تم تقدير الرسوم الجمركية للشحنة :tracking_number.'],
        'wallet_credited' => ['title' => 'تمت إضافة رصيد', 'body' => 'تمت إضافة :amount :currency إلى محفظتك.'],
        'payment_completed' => ['title' => 'تم الدفع', 'body' => 'تم دفع :amount :currency للشحنة :tracking_number.'],
        'settlement_paid' => ['title' => 'تم دفع التسوية', 'body' => 'تم دفع التسوية :settlement_id. المرجع: :reference.'],
        'bl_verified' => ['title' => 'تم التحقق من بوليصة الشحن', 'body' => 'تم التحقق من بوليصة الشحن الخاصة بالطلب :reference.'],
        'bl_rejected' => ['title' => 'بوليصة الشحن تحتاج إلى تصحيح', 'body' => 'تم رفض بوليصة الشحن الخاصة بالطلب :reference. يرجى تصحيحها وإعادة الإرسال.'],
        'shipment_departed' => ['title' => 'غادرت الشحنة', 'body' => 'غادرت الشحنة :tracking_number من :location.'],
        'shipment_eta_changed' => ['title' => 'تغيّر موعد الوصول', 'body' => 'أصبح موعد وصول الشحنة :tracking_number المتوقع :eta.'],
        'shipment_arrived' => ['title' => 'وصلت الشحنة', 'body' => 'وصلت الشحنة :tracking_number إلى :location.'],
        'sourcing_assigned' => ['title' => 'مهمة توريد جديدة', 'body' => 'تم إسناد مهمة التوريد :reference إلى مؤسستكم.'],
        'sourcing_clarification_asked' => ['title' => 'سؤال من بورتاك', 'body' => 'طرحت بورتاك سؤالاً على مهمة التوريد :reference.'],
    ],
];
