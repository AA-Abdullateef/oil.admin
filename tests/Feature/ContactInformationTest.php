<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ContactSetting;
use App\Models\Role;
use App\Models\User;
use App\Services\ContactSettingService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactInformationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $permissions = ['manage_settings'], string $roleSlug = 'admin'): User
    {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => ucfirst($roleSlug)]);
        foreach ($permissions as $slug) {
            $role->permissions()->firstOrCreate(['slug' => $slug], ['name' => $slug]);
        }

        $user = User::factory()->create(['status' => 'active']);
        $user->roles()->attach($role);

        return $user;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'whatsapp_url' => 'https://wa.me/2348012345678',
            'livechat_url' => 'https://chat.oilshares.example/support',
            'facebook_url' => 'https://facebook.com/oilshares',
            'instagram_url' => 'https://instagram.com/oilshares',
            'email' => 'contact@oilshares.example',
            'address' => "12 Marina Road,\nLagos, Nigeria",
            'google_maps_url' => 'https://maps.google.com/?q=12+Marina+Road+Lagos',
        ], $overrides);
    }

    private function save(User $admin, array $payload)
    {
        return $this->actingAs($admin)->put(route('admin.contact-information.update'), $payload);
    }

    // ── 2. Admin can create and update ───────────────────────────────

    public function test_admin_sees_an_empty_form_before_anything_is_configured(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.contact-information.edit'))
            ->assertOk()
            ->assertSee('Contact information')
            ->assertSee('Not configured yet')
            ->assertSee('Save contact information')
            ->assertSee('name="_token"', false)      // CSRF token is on the form
            ->assertSee('name="_method" value="PUT"', false);
    }

    public function test_admin_can_create_the_initial_contact_settings(): void
    {
        $admin = $this->admin();

        $this->save($admin, $this->validPayload())
            ->assertRedirect(route('admin.contact-information.edit'))
            ->assertSessionHas('success', 'Contact information created.')
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ContactSetting::count());
        $this->assertDatabaseHas('contact_settings', [
            'whatsapp_url' => 'https://wa.me/2348012345678',
            'email' => 'contact@oilshares.example',
            'google_maps_url' => 'https://maps.google.com/?q=12+Marina+Road+Lagos',
            'updated_by' => $admin->id,
            'singleton_key' => 'company',
        ]);
    }

    public function test_saved_values_are_loaded_back_into_the_form(): void
    {
        $admin = $this->admin();
        $this->save($admin, $this->validPayload());

        $this->actingAs($admin)
            ->get(route('admin.contact-information.edit'))
            ->assertOk()
            ->assertSee('value="https://wa.me/2348012345678"', false)
            ->assertSee('value="contact@oilshares.example"', false)
            ->assertSee('12 Marina Road,', false)
            ->assertSee('Update contact information')
            ->assertDontSee('Not configured yet');
    }

    public function test_admin_can_update_existing_settings_and_clear_optional_fields(): void
    {
        $admin = $this->admin();
        $this->save($admin, $this->validPayload());

        $this->save($admin, $this->validPayload([
            'facebook_url' => 'https://facebook.com/oilshares.official',
            'instagram_url' => '',          // cleared
            'email' => '  Support@OilShares.Example ',   // trimmed + lower-cased
        ]))
            ->assertSessionHas('success', 'Contact information updated.')
            ->assertSessionHasNoErrors();

        $setting = ContactSetting::current();
        $this->assertSame('https://facebook.com/oilshares.official', $setting->facebook_url);
        $this->assertNull($setting->instagram_url);
        $this->assertSame('support@oilshares.example', $setting->email);
        $this->assertSame('https://wa.me/2348012345678', $setting->whatsapp_url); // untouched
    }

    public function test_every_field_is_optional(): void
    {
        $this->save($this->admin(), [])->assertSessionHasNoErrors();

        $this->assertSame(1, ContactSetting::count());
        $this->assertNull(ContactSetting::current()->email);
    }

    // ── 3. Repeated updates never duplicate ──────────────────────────

    public function test_repeated_saves_keep_exactly_one_record(): void
    {
        $admin = $this->admin();

        foreach (range(1, 5) as $i) {
            $this->save($admin, $this->validPayload(['address' => "Address revision {$i}"]))
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(1, ContactSetting::count());
        $this->assertSame('Address revision 5', ContactSetting::current()->address);
    }

    public function test_the_database_itself_refuses_a_second_record(): void
    {
        ContactSetting::create(['email' => 'first@oilshares.example']);

        $this->expectException(UniqueConstraintViolationException::class);
        ContactSetting::create(['email' => 'second@oilshares.example']);
    }

    public function test_singleton_key_cannot_be_mass_assigned(): void
    {
        $setting = ContactSetting::create(['singleton_key' => 'something-else', 'email' => 'a@oilshares.example']);

        $this->assertSame(ContactSetting::SINGLETON_KEY, $setting->fresh()->singleton_key);
    }

    public function test_a_lost_first_save_race_is_retried_as_an_update(): void
    {
        ContactSetting::create(['email' => 'winner@oilshares.example']);

        // Simulates the losing side of a simultaneous first save: its first
        // attempt hits the unique key, the retry must update the existing row.
        $service = new class extends ContactSettingService {
            public int $attempts = 0;

            protected function persist(array $attributes): ContactSetting
            {
                if ($this->attempts++ === 0) {
                    throw new UniqueConstraintViolationException('mysql', 'insert into contact_settings', [], new \Exception('duplicate'));
                }

                return parent::persist($attributes);
            }
        };

        $saved = $service->save(['email' => 'loser@oilshares.example']);

        $this->assertSame(2, $service->attempts);
        $this->assertSame(1, ContactSetting::count());
        $this->assertSame('loser@oilshares.example', $saved->fresh()->email);
    }

    // ── 4. Validation ────────────────────────────────────────────────

    public static function invalidUrls(): array
    {
        return [
            'plain text' => ['not a url'],
            'no scheme' => ['facebook.com/oilshares'],
            'javascript scheme' => ['javascript:alert(1)'],
            'ftp scheme' => ['ftp://files.example.com/a'],
            'file scheme' => ['file:///etc/passwd'],
            'data scheme' => ['data:text/html;base64,PHNjcmlwdD4='],
            'embedded credentials' => ['https://admin:secret@example.com/chat'],
            'space in host' => ['https://exa mple.com'],
            'scheme only' => ['https://'],
            'too long' => ['https://example.com/'.str_repeat('a', 2100)],
        ];
    }

    #[DataProvider('invalidUrls')]
    public function test_malformed_urls_are_rejected_for_every_restricted_url_field(string $bad): void
    {
        $admin = $this->admin();

        foreach (['whatsapp_url', 'facebook_url', 'instagram_url', 'google_maps_url'] as $field) {
            $this->save($admin, $this->validPayload([$field => $bad]))
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, ContactSetting::count());
    }

    public static function invalidEmails(): array
    {
        return [
            'no at sign' => ['not-an-email'],
            'no domain' => ['user@'],
            'no tld' => ['user@localhost'],
            'spaces' => ['us er@example.com'],
            'double at' => ['a@@example.com'],
            'too long' => [str_repeat('a', 250).'@example.com'],
        ];
    }

    #[DataProvider('invalidEmails')]
    public function test_malformed_emails_are_rejected(string $bad): void
    {
        $this->save($this->admin(), $this->validPayload(['email' => $bad]))
            ->assertSessionHasErrors('email');

        $this->assertSame(0, ContactSetting::count());
    }

    public function test_invalid_submission_keeps_old_values_and_shows_field_errors(): void
    {
        $admin = $this->admin();
        $this->save($admin, $this->validPayload());

        // Follow the redirect back to the form so we assert what the admin actually sees.
        $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('admin.contact-information.edit'))
            ->put(route('admin.contact-information.update'), $this->validPayload([
                'facebook_url' => 'nope',
                'email' => 'bad-email',
            ]))
            ->assertOk()
            ->assertSee('highlighted fields')
            ->assertSee('The Facebook page URL must be a valid http or https link')
            ->assertSee('The contact email must be a valid email address.')
            ->assertSee('value="nope"', false);          // the rejected input is kept for correction

        // ...and nothing was persisted.
        $this->assertSame('https://facebook.com/oilshares', ContactSetting::current()->facebook_url);
        $this->assertSame('contact@oilshares.example', ContactSetting::current()->email);
    }

    public function test_both_http_and_https_links_are_accepted(): void
    {
        $this->save($this->admin(), $this->validPayload([
            'whatsapp_url' => 'http://wa.me/2348012345678',
            'livechat_url' => 'https://chat.example.com/?room=support&lang=en#start',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, ContactSetting::count());
    }

    // ── Live chat: any integration entry point, not just an http(s) URL ──

    private function chatSnippet(): string
    {
        return "<!--Start of Chat Script-->\n<script type=\"text/javascript\">\n"
            ."var Chat_API = Chat_API || {}, Chat_LoadStart = new Date();\n"
            ."(function(){ var s1=document.createElement(\"script\"), s0=document.getElementsByTagName(\"script\")[0];\n"
            ."s1.async=true; s1.src='https://embed.chat-provider.example/abc123/default'; s0.parentNode.insertBefore(s1,s0); })();\n"
            ."</script>\n<!--End of Chat Script-->";
    }

    public static function livechatValues(): array
    {
        return [
            'https link' => ['https://chat.oilshares.example/support'],
            'http link' => ['http://chat.oilshares.example/support'],
            'javascript scheme' => ['javascript:void(Chat.open())'],
            'custom app scheme' => ['tawk://chat/open'],
            'plain text entry point' => ['window.OilChat.open()'],
            'link with credentials-like text' => ['https://user@chat.example.com/x'],
        ];
    }

    #[DataProvider('livechatValues')]
    public function test_livechat_accepts_any_value_not_only_http_urls(string $value): void
    {
        $this->save($this->admin(), $this->validPayload(['livechat_url' => $value]))
            ->assertSessionHasNoErrors();

        $this->assertSame($value, ContactSetting::current()->livechat_url);
    }

    public function test_livechat_embed_script_is_stored_and_published_verbatim(): void
    {
        $snippet = $this->chatSnippet();
        $this->save($this->admin(), $this->validPayload(['livechat_url' => $snippet]))
            ->assertSessionHasNoErrors();

        $this->assertSame($snippet, ContactSetting::current()->livechat_url);
        $this->assertSame($snippet, $this->getJson('/api/v1/contact-information')->assertOk()->json('data.livechat_url'));
    }

    public function test_livechat_value_may_exceed_the_old_2048_character_limit(): void
    {
        // Proves the column was widened (a varchar(2048) would reject or truncate this on MySQL/MariaDB).
        $long = '<script>'.str_repeat('a', 5000).'</script>';
        $this->save($this->admin(), $this->validPayload(['livechat_url' => $long]))->assertSessionHasNoErrors();

        $this->assertSame($long, ContactSetting::current()->fresh()->livechat_url);
    }

    public function test_livechat_length_is_capped_at_10000_characters(): void
    {
        $admin = $this->admin();

        $this->save($admin, $this->validPayload(['livechat_url' => str_repeat('x', 10000)]))->assertSessionHasNoErrors();
        $this->save($admin, $this->validPayload(['livechat_url' => str_repeat('x', 10001)]))->assertSessionHasErrors('livechat_url');

        $this->assertSame(10000, strlen(ContactSetting::current()->livechat_url));
    }

    public function test_livechat_can_be_cleared(): void
    {
        $admin = $this->admin();
        $this->save($admin, $this->validPayload(['livechat_url' => $this->chatSnippet()]));
        $this->save($admin, $this->validPayload(['livechat_url' => '']))->assertSessionHasNoErrors();

        $this->assertNull(ContactSetting::current()->livechat_url);
        $this->assertNull($this->getJson('/api/v1/contact-information')->json('data.livechat_url'));
    }

    public function test_a_livechat_script_does_not_loosen_the_other_link_fields(): void
    {
        $this->save($this->admin(), $this->validPayload([
            'livechat_url' => $this->chatSnippet(),
            'facebook_url' => 'javascript:alert(1)',
        ]))->assertSessionHasErrors('facebook_url');

        $this->assertSame(0, ContactSetting::count());
    }

    public function test_admin_form_escapes_a_stored_script_instead_of_running_it(): void
    {
        $evil = "</textarea><script>alert('admin-xss')</script>";
        $admin = $this->admin();
        $this->save($admin, $this->validPayload(['livechat_url' => $evil]));

        $html = $this->actingAs($admin)->get(route('admin.contact-information.edit'))->assertOk()->getContent();

        $this->assertStringNotContainsString("<script>alert('admin-xss')</script>", $html);
        $this->assertStringContainsString('&lt;/textarea&gt;&lt;script&gt;', $html);
    }

    // ── 5. Authorization ─────────────────────────────────────────────

    public function test_guests_cannot_view_or_modify_settings(): void
    {
        $this->get(route('admin.contact-information.edit'))->assertRedirect();
        $this->put(route('admin.contact-information.update'), $this->validPayload())->assertRedirect();

        $this->assertSame(0, ContactSetting::count());
    }

    public function test_non_admin_users_cannot_view_or_modify_settings(): void
    {
        $user = $this->admin([], 'user');

        $this->actingAs($user)->get(route('admin.contact-information.edit'))->assertRedirect();
        $this->actingAs($user)->put(route('admin.contact-information.update'), $this->validPayload())->assertRedirect();

        $this->assertSame(0, ContactSetting::count());
    }

    public function test_an_admin_without_manage_settings_is_forbidden(): void
    {
        $admin = $this->admin([]);

        $this->actingAs($admin)->get(route('admin.contact-information.edit'))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.contact-information.update'), $this->validPayload())->assertForbidden();

        $this->assertSame(0, ContactSetting::count());
    }

    public function test_a_user_with_an_unrecognised_role_cannot_overwrite_existing_settings(): void
    {
        $this->save($this->admin(), $this->validPayload());
        $before = ContactSetting::current()->only(['email', 'whatsapp_url']);

        $outsider = User::factory()->create(['status' => 'active']);
        $outsider->roles()->attach(Role::create(['slug' => 'support_agent', 'name' => 'Support agent']));

        $this->actingAs($outsider)
            ->put(route('admin.contact-information.update'), $this->validPayload(['email' => 'evil@example.com']))
            ->assertRedirect();

        $this->assertSame($before, ContactSetting::current()->only(['email', 'whatsapp_url']));
    }

    public function test_an_admin_without_the_permission_cannot_overwrite_existing_settings(): void
    {
        $this->save($this->admin(), $this->validPayload());
        $before = ContactSetting::current()->only(['email', 'whatsapp_url']);

        // Role 'admin' already carries manage_settings from the first save, so use a
        // second admin-panel role slug ('super_admin' bypasses, so 'admin' is the only
        // real way to get "admin without permission"): strip the permission first.
        Role::where('slug', 'admin')->first()->permissions()->detach();

        $this->actingAs(User::whereHas('roles', fn ($q) => $q->where('slug', 'admin'))->first())
            ->put(route('admin.contact-information.update'), $this->validPayload(['email' => 'evil@example.com']))
            ->assertForbidden();

        $this->assertSame($before, ContactSetting::current()->only(['email', 'whatsapp_url']));
    }

    public function test_super_admin_can_manage_settings(): void
    {
        $super = $this->admin([], 'super_admin');

        $this->save($super, $this->validPayload())->assertSessionHasNoErrors();
        $this->assertSame(1, ContactSetting::count());
    }

    public function test_the_admin_update_route_is_not_exposed_on_the_api(): void
    {
        $this->putJson('/api/v1/contact-information', $this->validPayload())->assertStatus(405);
        $this->postJson('/api/v1/contact-information', $this->validPayload())->assertStatus(405);
        $this->assertSame(0, ContactSetting::count());
    }

    // ── 6 + 7. Public API ────────────────────────────────────────────

    public function test_public_api_returns_the_saved_values_without_authentication(): void
    {
        $this->save($this->admin(), $this->validPayload());

        // No actingAs / token: the endpoint is public.
        auth()->forgetGuards();

        $this->getJson('/api/v1/contact-information')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Contact information retrieved.',
                'data' => [
                    'whatsapp_url' => 'https://wa.me/2348012345678',
                    'livechat_url' => 'https://chat.oilshares.example/support',
                    'facebook_url' => 'https://facebook.com/oilshares',
                    'instagram_url' => 'https://instagram.com/oilshares',
                    'email' => 'contact@oilshares.example',
                    'email_url' => 'mailto:contact@oilshares.example',
                    'location' => [
                        'address' => "12 Marina Road,\nLagos, Nigeria",
                        'google_maps_url' => 'https://maps.google.com/?q=12+Marina+Road+Lagos',
                    ],
                ],
            ]);
    }

    public function test_public_api_never_leaks_internal_columns(): void
    {
        $this->save($this->admin(), $this->validPayload());

        $payload = $this->getJson('/api/v1/contact-information')->assertOk()->json('data');

        foreach (['id', 'singleton_key', 'updated_by', 'created_at', 'updated_at', 'updated_by_name'] as $private) {
            $this->assertArrayNotHasKey($private, $payload);
        }
    }

    public function test_public_api_when_nothing_is_configured_returns_the_same_shape_with_nulls(): void
    {
        $this->getJson('/api/v1/contact-information')
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'Contact information has not been configured yet.',
                'data' => [
                    'whatsapp_url' => null,
                    'livechat_url' => null,
                    'facebook_url' => null,
                    'instagram_url' => null,
                    'email' => null,
                    'email_url' => null,
                    'location' => ['address' => null, 'google_maps_url' => null],
                ],
            ]);
    }

    public function test_public_api_reflects_cleared_fields_and_partial_configuration(): void
    {
        $admin = $this->admin();
        $this->save($admin, ['email' => 'only@oilshares.example']);

        $data = $this->getJson('/api/v1/contact-information')->assertOk()->json('data');
        $this->assertSame('only@oilshares.example', $data['email']);
        $this->assertSame('mailto:only@oilshares.example', $data['email_url']);
        $this->assertNull($data['whatsapp_url']);

        $this->save($admin, ['email' => '']);
        $data = $this->getJson('/api/v1/contact-information')->json('data');
        $this->assertNull($data['email']);
        $this->assertNull($data['email_url']);
    }

    // ── Audit trail + navigation ─────────────────────────────────────

    public function test_creating_and_updating_settings_is_audit_logged(): void
    {
        $admin = $this->admin();
        $this->save($admin, $this->validPayload());
        $this->save($admin, $this->validPayload(['email' => 'new@oilshares.example']));
        $this->save($admin, $this->validPayload(['email' => 'new@oilshares.example'])); // no change → no log

        $events = AuditLog::where('auditable_type', ContactSetting::class)->orderBy('created_at')->pluck('event')->all();

        $this->assertSame(['created', 'updated'], $events);
        $this->assertSame($admin->id, AuditLog::where('auditable_type', ContactSetting::class)->first()->user_id);
    }

    public function test_sidebar_links_to_the_contact_information_page(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee(route('admin.contact-information.edit'), false)
            ->assertSee('Contact Information');
    }

    // ── 8. Existing behaviour is untouched ───────────────────────────

    public function test_existing_platform_settings_endpoint_is_unchanged(): void
    {
        $this->getJson('/api/v1/settings')->assertOk()->assertJsonPath('success', true);
        $this->assertNotSame(route('admin.settings.index'), route('admin.contact-information.edit'));
    }
}
