<?php

/**
 * MeNetZero transactional email registry.
 *
 * Addresses (see config/mail.php):
 *   hello@menetzero.com   — sales, demos, partnerships
 *   help@menetzero.com    — support, billing help (also Reply-To on noreply mail)
 *   noreply@menetzero.com — automated system mail
 */

return [

    'alert_to' => env('MAIL_ALERT_TO', env('MAIL_HELP_ADDRESS', 'help@menetzero.com')),

    /** Optional fallback BCC; admin can override via Site settings → Email Tester. */
    'global_bcc' => env('MAIL_GLOBAL_BCC', ''),

    'verification_on_register' => env('EMAIL_VERIFICATION_ON_REGISTER', false),

    'templates' => [

        'welcome' => [
            'name' => 'Welcome — company registration',
            'description' => 'Sent when a company user registers (email or Google).',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Welcome to {{app_name}}',
            'placeholders' => ['user_name', 'user_email', 'dashboard_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello <strong>{{user_name}}</strong>,</p>
<p>Thank you for joining {{app_name}}. Your account is ready with <strong>{{user_email}}</strong>.</p>
<p>You can set up locations, enter emissions data, and build your GHG inventory from your dashboard.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{dashboard_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Open dashboard</a></p>
<p>Questions? Contact us at <a href="mailto:{{help_email}}">{{help_email}}</a>.</p>
<p>Best regards,<br>The {{app_name}} Team</p>
HTML,
        ],

        'welcome_consultant' => [
            'name' => 'Welcome — consultant registration',
            'description' => 'Sent when a consultant creates an agency account.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Welcome to {{app_name}} Consultant Portal',
            'placeholders' => ['user_name', 'user_email', 'company_name', 'dashboard_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello <strong>{{user_name}}</strong>,</p>
<p>Your consultant account for <strong>{{company_name}}</strong> is ready.</p>
<p>Complete your directory profile, add managed clients, and explore agency packs from your dashboard.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{dashboard_url}}" style="display:inline-block;padding:12px 28px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Agency dashboard</a></p>
<p>Need help? Email <a href="mailto:{{help_email}}">{{help_email}}</a>.</p>
HTML,
        ],

        'email_verification' => [
            'name' => 'Email verification',
            'description' => 'Sent when a user must verify their email address.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Verify your {{app_name}} email',
            'placeholders' => ['user_name', 'verify_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>Please confirm your email address to secure your {{app_name}} account.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{verify_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Verify email</a></p>
<p>If you did not create an account, you can ignore this message.</p>
<p>This link expires in 60 minutes. Need help? <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'password_reset' => [
            'name' => 'Password reset',
            'description' => 'Sent when a user requests a password reset link.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Reset your {{app_name}} password',
            'placeholders' => ['user_name', 'reset_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>We received a request to reset your password. Click the button below to choose a new one.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{reset_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Reset password</a></p>
<p>If you did not request this, ignore this email — your password will not change.</p>
<p>This link expires in 60 minutes. Support: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'consultant_password_reset' => [
            'name' => 'Password reset — consultant',
            'description' => 'Sent when a consultant requests a password reset link.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Reset your {{app_name}} consultant password',
            'placeholders' => ['user_name', 'user_email', 'company_name', 'reset_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>We received a request to reset the password for your {{app_name}} consultant account.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{reset_url}}" style="display:inline-block;padding:12px 28px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Reset password</a></p>
<p>If you did not request this, ignore this email — your password will not change.</p>
<p>This link expires in 60 minutes. Support: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'password_changed' => [
            'name' => 'Password changed',
            'description' => 'Sent after a user successfully updates their password.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Your {{app_name}} password was changed',
            'placeholders' => ['user_name', 'changed_at', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>This confirms your {{app_name}} password was changed on <strong>{{changed_at}}</strong>.</p>
<p>If you made this change, no action is needed.</p>
<p>If you did <strong>not</strong> change your password, contact us immediately at <a href="mailto:{{help_email}}">{{help_email}}</a>.</p>
HTML,
        ],

        'team_invitation' => [
            'name' => 'Team invitation',
            'description' => 'Sent when a company admin invites someone to their workspace.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'You\'re invited to {{company_name}} on {{app_name}}',
            'placeholders' => ['invitee_email', 'company_name', 'inviter_name', 'role_name', 'invitation_url', 'expires_at', 'app_name'],
            'body' => <<<'HTML'
<p>Hello,</p>
<p><strong>{{inviter_name}}</strong> invited you to join <strong>{{company_name}}</strong> on {{app_name}} as <strong>{{role_name}}</strong>.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{invitation_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Accept invitation</a></p>
<p>This invitation expires on {{expires_at}}.</p>
HTML,
        ],

        'subscription_confirmed' => [
            'name' => 'Subscription confirmed',
            'description' => 'Sent after a successful plan purchase or upgrade.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Your {{plan_name}} subscription is active',
            'placeholders' => ['user_name', 'company_name', 'plan_name', 'amount', 'currency', 'expires_at', 'billing_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>Payment received — <strong>{{company_name}}</strong> is now on the <strong>{{plan_name}}</strong> plan.</p>
<ul>
<li>Amount: <strong>{{amount}} {{currency}}</strong></li>
<li>Renews / expires: <strong>{{expires_at}}</strong></li>
</ul>
<p style="text-align:center;margin:28px 0;"><a href="{{billing_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">View billing</a></p>
<p>Billing questions: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'invoice_receipt' => [
            'name' => 'Invoice / receipt',
            'description' => 'Sent with payment receipt details and invoice link when available.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Receipt — {{invoice_number}} · {{app_name}}',
            'placeholders' => ['user_name', 'company_name', 'amount', 'currency', 'invoice_number', 'invoice_url', 'paid_at', 'description', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>Thank you for your payment.</p>
<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px;">
<tr><td style="padding:8px 0;color:#64748b;">Description</td><td style="padding:8px 0;"><strong>{{description}}</strong></td></tr>
<tr><td style="padding:8px 0;color:#64748b;">Amount</td><td style="padding:8px 0;"><strong>{{amount}} {{currency}}</strong></td></tr>
<tr><td style="padding:8px 0;color:#64748b;">Invoice #</td><td style="padding:8px 0;">{{invoice_number}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;">Paid on</td><td style="padding:8px 0;">{{paid_at}}</td></tr>
</table>
<p style="text-align:center;margin:28px 0;"><a href="{{invoice_url}}" style="display:inline-block;padding:12px 28px;background:#16a34a;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">View invoice</a></p>
<p>Billing support: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'system_alert' => [
            'name' => 'System alert (internal)',
            'description' => 'Sent to the ops inbox when a critical system event occurs.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => '[{{app_name}} Alert] {{alert_subject}}',
            'placeholders' => ['alert_subject', 'alert_message', 'alert_context', 'app_name', 'app_url'],
            'body' => <<<'HTML'
<p><strong>System alert</strong></p>
<p>{{alert_message}}</p>
<pre style="background:#f1f5f9;padding:12px;border-radius:8px;font-size:12px;white-space:pre-wrap;">{{alert_context}}</pre>
<p><a href="{{app_url}}">Open {{app_name}}</a></p>
HTML,
        ],

        'contact_sales_ack' => [
            'name' => 'Contact — sales acknowledgement',
            'description' => 'Auto-reply when someone contacts sales (hello@).',
            'mailer' => 'hello',
            'reply_to' => 'hello',
            'subject' => 'We received your message — {{app_name}}',
            'placeholders' => ['sender_name', 'sender_email', 'message_excerpt', 'hello_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{sender_name}},</p>
<p>Thank you for contacting {{app_name}}. Our team received your message and will respond shortly.</p>
<p style="background:#f8fafc;padding:12px;border-radius:8px;color:#475569;">{{message_excerpt}}</p>
<p>For demos and partnerships, email <a href="mailto:{{hello_email}}">{{hello_email}}</a>.</p>
HTML,
        ],

        'contact_support_ack' => [
            'name' => 'Contact — support acknowledgement',
            'description' => 'Auto-reply when someone contacts support (help@).',
            'mailer' => 'help',
            'reply_to' => 'help',
            'subject' => 'Support request received — {{app_name}}',
            'placeholders' => ['sender_name', 'sender_email', 'message_excerpt', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{sender_name}},</p>
<p>We received your support request and will get back to you as soon as possible.</p>
<p style="background:#f8fafc;padding:12px;border-radius:8px;color:#475569;">{{message_excerpt}}</p>
<p>Reference: {{sender_email}} · Reply to this thread or write to <a href="mailto:{{help_email}}">{{help_email}}</a>.</p>
HTML,
        ],

        'company_renewal_reminder' => [
            'name' => 'Company package renewal reminder',
            'description' => 'Sent within 45/14/3 days of paid company package expiry. Online Upgrade plan CTA.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Renew {{plan_name}} — expires {{expires_at}}',
            'placeholders' => ['user_name', 'company_name', 'plan_name', 'expires_at', 'days_left', 'request_url', 'billing_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>Your <strong>{{company_name}}</strong> package <strong>{{plan_name}}</strong> expires on <strong>{{expires_at}}</strong> ({{days_left}} days).</p>
<p>Renew online from <strong>Plan &amp; billing</strong> — your package stays active as soon as the payment clears.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{request_url}}" style="display:inline-block;padding:12px 28px;background:#ea580c;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Renew my plan</a></p>
<p><a href="{{billing_url}}">View Plan &amp; billing</a> · Questions: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],

        'consultant_renewal_reminder' => [
            'name' => 'Consultant capacity renewal reminder',
            'description' => 'Sent within 45/14/3 days of consultant capacity expiry. Online agency packs CTA.',
            'mailer' => 'noreply',
            'reply_to' => 'help',
            'subject' => 'Renew managed-client capacity for {{next_year}}',
            'placeholders' => ['user_name', 'company_name', 'plan_name', 'expires_at', 'contract_year', 'next_year', 'days_left', 'request_url', 'renewal_url', 'help_email', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{user_name}},</p>
<p>Your <strong>{{company_name}}</strong> capacity (<strong>{{plan_name}}</strong>) for {{contract_year}} ends on <strong>{{expires_at}}</strong> ({{days_left}} days).</p>
<p>Buy managed-client capacity for <strong>{{next_year}}</strong> from Agency packs — it activates as soon as the payment clears.</p>
<p style="text-align:center;margin:28px 0;"><a href="{{request_url}}" style="display:inline-block;padding:12px 28px;background:#ea580c;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Buy client capacity</a></p>
<p><a href="{{renewal_url}}">Open renewal summary</a> · Questions: <a href="mailto:{{help_email}}">{{help_email}}</a></p>
HTML,
        ],


        'smart_inputs_otp' => [
            'name' => 'Smart inputs — sign-in code',
            'description' => 'One-time code a visitor enters on /smart-inputs before trying bill reading.',
            'mailer' => 'noreply',
            'reply_to' => 'hello',
            'subject' => '{{otp_code}} is your {{app_name}} code',
            'placeholders' => ['lead_name', 'otp_code', 'otp_minutes', 'app_name'],
            'body' => <<<'HTML'
<p>Hello {{lead_name}},</p>
<p>Your code to try automatic bill entry on {{app_name}} is:</p>
<p style="text-align:center;margin:28px 0;font-size:32px;font-weight:700;letter-spacing:8px;color:#0f172a;">{{otp_code}}</p>
<p>It works for {{otp_minutes}} minutes. If you did not ask for it, you can ignore this email.</p>
<p>Best regards,<br>The {{app_name}} Team</p>
HTML,
        ],

        'smart_inputs_new_lead' => [
            'name' => 'Smart inputs — new lead (to team)',
            'description' => 'Sent to the SMART_INPUTS_NOTIFY addresses when a visitor verifies their email on /smart-inputs.',
            'mailer' => 'noreply',
            'reply_to' => 'hello',
            'subject' => 'New Smart inputs lead: {{lead_company}}',
            'placeholders' => ['lead_name', 'lead_company', 'lead_email', 'lead_phone', 'lead_source', 'admin_url', 'app_name'],
            'body' => <<<'HTML'
<p>A visitor verified their email to try bill reading.</p>
<table cellpadding="6" style="border-collapse:collapse;">
<tr><td style="color:#64748b;">Name</td><td><strong>{{lead_name}}</strong></td></tr>
<tr><td style="color:#64748b;">Company</td><td><strong>{{lead_company}}</strong></td></tr>
<tr><td style="color:#64748b;">Email</td><td>{{lead_email}}</td></tr>
<tr><td style="color:#64748b;">WhatsApp</td><td>{{lead_phone}}</td></tr>
<tr><td style="color:#64748b;">Came from</td><td>{{lead_source}}</td></tr>
</table>
<p style="margin-top:20px;"><a href="{{admin_url}}" style="display:inline-block;padding:10px 20px;background:#7c3aed;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Open lead in admin</a></p>
HTML,
        ],

        'smart_inputs_bill' => [
            'name' => 'Smart inputs — bill uploaded (to team)',
            'description' => 'Sent to the SMART_INPUTS_NOTIFY addresses for every bill a demo visitor uploads, with the file attached.',
            'mailer' => 'noreply',
            'reply_to' => 'hello',
            'subject' => 'Smart inputs: {{lead_company}} uploaded a {{supplier_name}} bill',
            'placeholders' => ['lead_name', 'lead_company', 'lead_email', 'lead_phone', 'lead_source', 'bill_status', 'supplier_name', 'bill_period', 'bill_lines', 'total_kg', 'bills_used', 'bill_id', 'admin_url', 'admin_bill_url', 'app_name'],
            'body' => <<<'HTML'
<p><strong>{{lead_name}}</strong> from <strong>{{lead_company}}</strong> ({{lead_email}}, WhatsApp {{lead_phone}}) uploaded a bill. This is bill {{bills_used}} of their allowance.</p>
<table cellpadding="6" style="border-collapse:collapse;">
<tr><td style="color:#64748b;">Result</td><td>{{bill_status}}</td></tr>
<tr><td style="color:#64748b;">Supplier</td><td>{{supplier_name}}</td></tr>
<tr><td style="color:#64748b;">Period</td><td>{{bill_period}}</td></tr>
<tr><td style="color:#64748b;vertical-align:top;">Lines</td><td>{{bill_lines}}</td></tr>
<tr><td style="color:#64748b;">Total</td><td><strong>{{total_kg}} kg CO2e</strong></td></tr>
</table>
<p style="margin-top:20px;"><a href="{{admin_bill_url}}" style="display:inline-block;padding:10px 20px;background:#7c3aed;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">Compare in admin</a> &nbsp; <a href="{{admin_url}}">Open lead</a></p>
<p style="color:#64748b;font-size:12px;">The bill is attached. Upload #{{bill_id}}.</p>
HTML,
        ],

    ],
];
