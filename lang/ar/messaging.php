<?php

return [
    'link_hidden' => '[رابط الدخول مخفي]',
    'flash' => [
        'sent' => 'أُرسلت الرسالة.',
        'not_configured' => 'تم الحفظ دون إرسال: هذه القناة غير مُعدّة للمدرسة بعد.',
        'failed' => 'تعذّر إرسال الرسالة. راجعوا صندوق الرسائل للتفاصيل.',
        'offer_sent' => 'أُرسل العرض إلى ولي الأمر.',
        'offer_saved_not_sent' => 'سُجّل العرض كمُرسل، لكن لم يُرسل أي بريد: البريد غير مُعدّ لهذه المدرسة.',
        'offer_saved_failed' => 'سُجّل العرض كمُرسل، لكن فشل إرسال البريد. راجعوا صندوق الرسائل.',
        'workflow_saved' => 'تم حفظ سير العمل.',
        'workflow_deleted' => 'تم حذف سير العمل.',
        'broadcast_queued' => 'أُضيف البث إلى قائمة الإرسال وسيبدأ خلال لحظات.',
        'broadcast_scheduled' => 'تمت جدولة البث.',
        'broadcast_cancelled' => 'أُلغي البث.',
        'test_sent' => 'أُرسلت رسالة التجربة.',
    ],
    'inbox' => ['subject' => 'رسالة'],
    'broadcast' => ['test_prefix' => '[تجربة]'],
    'automation' => [
        'default_task' => 'متابعة',
        'default_body' => 'شكرًا لرسالتكم يا {parent}. سيتواصل معكم فريقنا قريبًا.',
        'no_steps' => 'أضيفوا خطوة واحدة على الأقل.',
    ],
    'notify' => [
        'lead_assigned' => 'تم إسناد عميل محتمل جديد إليك: :name (:ref)',
        'application_assigned' => 'تم إسناد الطلب :ref إليك',
        'ticket_assigned' => 'تم إسناد التذكرة :ref إليك: :subject',
        'parent_replied' => 'ردّ :name عبر :channel',
        'ticket_sla' => 'تجاوزت التذكرة :ref وقت الاستجابة',
        'inquiry_overdue_first_reply' => 'تأخر الرد الأول: :name (:ref)',
        'inquiry_overdue_follow_up' => 'تأخرت المتابعة: :name (:ref)',
        'inquiry_overdue_escalated' => 'تصعيد، متأخر دون إجراء: :name (:ref)',
        'workflow' => 'سير العمل ":workflow": :text',
    ],
];
