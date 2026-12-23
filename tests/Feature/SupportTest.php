<?php

namespace Tests\Feature;

use App\Mail\SupportNotificationMail;
use App\Mail\SupportReplyMail;
use App\Models\Admin;
use App\Models\Setting;
use App\Models\SupportMessage;
use App\Models\SupportReply;
use App\Support\Security\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Solves a captcha challenge the way the browser widget does. */
    private function captcha(): string
    {
        $challenge = $this->getJson('/support/challenge')->assertOk()->json();
        $p = $challenge['parameters'];
        for ($counter = 0; ; $counter++) {
            $key = hash('sha256', hex2bin($p['salt']).hex2bin($p['nonce']).pack('N', $counter));
            if (str_starts_with($key, $p['keyPrefix'])) {
                break;
            }
        }

        return base64_encode(json_encode(['challenge' => $challenge, 'solution' => ['counter' => $counter, 'derivedKey' => $key, 'time' => 1]]));
    }

    private function admin(): Admin
    {
        $admin = Admin::query()->create(['email' => 'boss@scim.org', 'name' => 'Boss']);
        $admin->forceFill(['totp_secret' => Totp::generateSecret(), 'totp_confirmed_at' => now()])->save();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_visitor_sends_message_stored_encrypted_not_emailed(): void
    {
        Mail::fake();

        $this->get('/support')->assertOk()->assertSee('Contact support');
        $this->post('/support', ['email' => 'Doc@Example.com', 'subject' => 'Export', 'message' => 'How do I export data?', 'altcha' => $this->captcha()])
            ->assertRedirect('/support');

        $msg = SupportMessage::query()->sole();
        $this->assertSame('doc@example.com', $msg->email);
        $this->assertSame('new', $msg->status);
        $raw = DB::table('support_messages')->first();
        $this->assertStringNotContainsString('doc@example.com', $raw->email);
        $this->assertStringNotContainsString('export', $raw->message);
        Mail::assertNothingSent();
    }

    public function test_admins_get_a_reminder_without_the_message(): void
    {
        Mail::fake();
        Setting::put('support_notify_emails', "mpassov@example.com\nsecond@example.com");

        $this->post('/support', ['email' => 'doc@example.com', 'subject' => 'Secret subject', 'message' => 'Private question text', 'altcha' => $this->captcha()])
            ->assertRedirect('/support');

        Mail::assertSent(SupportNotificationMail::class, function (SupportNotificationMail $m) {
            $html = $m->render();
            $this->assertStringContainsString('/admin/support', $html);
            $this->assertStringNotContainsString('Private question', $html);
            $this->assertStringNotContainsString('Secret subject', $html);
            $this->assertStringNotContainsString('doc@example.com', $html);

            return $m->hasTo('mpassov@example.com') && $m->hasTo('second@example.com');
        });
        Mail::assertNotSent(SupportReplyMail::class);
        $this->assertSame(1, SupportMessage::query()->count());
    }

    public function test_admin_sets_notification_addresses(): void
    {
        $this->admin();

        $this->post('/admin/emails/settings', ['support_email' => 'support@example.com', 'support_notify_emails' => 'not-an-email'])
            ->assertSessionHasErrors('support_notify_emails');
        $this->post('/admin/emails/settings', ['support_email' => 'support@example.com', 'support_notify_emails' => 'MPassov@Example.com, other@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['mpassov@example.com', 'other@example.com'], Setting::supportNotifyEmails());
        $this->get('/admin/emails')->assertOk()->assertSee('Notify about new support messages')->assertSee('mpassov@example.com');
    }

    public function test_captcha_is_required_and_checked(): void
    {
        $form = ['email' => 'doc@example.com', 'subject' => 'Hello', 'message' => 'A question about prices'];

        $this->post('/support', $form + ['altcha' => base64_encode('{"challenge":null}')])->assertSessionHasErrors('altcha');

        $captcha = $this->captcha();
        $forged = json_decode(base64_decode($captcha), true);
        $forged['challenge']['parameters']['keyPrefix'] = '00';
        $this->post('/support', $form + ['altcha' => base64_encode(json_encode($forged))])->assertSessionHasErrors('altcha');

        $wrong = json_decode(base64_decode($captcha), true);
        $wrong['solution']['counter']++;
        $this->post('/support', $form + ['altcha' => base64_encode(json_encode($wrong))])->assertSessionHasErrors('altcha');

        $this->post('/support', $form)->assertSessionHasErrors('altcha');
        $this->assertSame(0, SupportMessage::query()->count());
    }

    public function test_captcha_can_be_used_only_once(): void
    {
        $form = ['email' => 'doc@example.com', 'subject' => 'Hello', 'message' => 'A question about prices', 'altcha' => $this->captcha()];

        $this->post('/support', $form)->assertSessionHasNoErrors();
        $this->post('/support', $form)->assertSessionHasErrors('altcha');
        $this->assertSame(1, SupportMessage::query()->count());
    }

    public function test_expired_captcha_is_rejected(): void
    {
        $captcha = $this->captcha();
        $this->travel(11)->minutes();

        $this->post('/support', ['email' => 'doc@example.com', 'subject' => 'Hello', 'message' => 'A question about prices', 'altcha' => $captcha])
            ->assertSessionHasErrors('altcha');
        $this->assertSame(0, SupportMessage::query()->count());
    }

    public function test_honeypot_drops_bots(): void
    {
        $this->post('/support', ['email' => 'bot@spam.com', 'subject' => 'x', 'message' => 'buy buy buy buy', 'website' => 'http://spam'])
            ->assertRedirect('/support');
        $this->assertSame(0, SupportMessage::query()->count());
    }

    public function test_admin_replies_by_email_and_status_changes(): void
    {
        Mail::fake();
        $msg = SupportMessage::query()->create(['email' => 'doc@example.com', 'subject' => 'Help', 'message' => 'Question <b>here</b>']);
        $this->admin();

        $this->get('/admin/support')->assertOk()->assertSee('Help');
        $this->get("/admin/support/{$msg->public_id}")->assertOk()->assertSee('Question &lt;b&gt;here&lt;/b&gt;', false);

        $this->post("/admin/support/{$msg->public_id}/reply", ['body' => "Hello\nAnswer"])->assertRedirect();
        Mail::assertSent(SupportReplyMail::class, fn ($m) => $m->hasTo('doc@example.com'));
        $this->assertSame('answered', $msg->fresh()->status);
        $this->assertSame(1, $msg->replies()->count());

        $this->post("/admin/support/{$msg->public_id}/status", ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $msg->fresh()->status);
    }

    public function test_reply_email_renders_escaped(): void
    {
        $msg = SupportMessage::query()->create(['email' => 'doc@example.com', 'subject' => 'Help', 'message' => '<script>x</script>']);
        $reply = $msg->replies()->create(['body' => 'Answer']);

        $html = (new SupportReplyMail($msg, $reply))->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('Answer', $html);
    }

    public function test_guests_and_doctors_cannot_read_messages(): void
    {
        $msg = SupportMessage::query()->create(['email' => 'doc@example.com', 'subject' => 'Help', 'message' => 'Secret question']);

        $this->get('/admin/support')->assertRedirect('/admin/login');
        $this->get("/admin/support/{$msg->public_id}")->assertRedirect('/admin/login');
    }

    public function test_admin_deletes_message_with_replies(): void
    {
        $msg = SupportMessage::query()->create(['email' => 'doc@example.com', 'subject' => 'Help', 'message' => 'Question']);
        $msg->replies()->create(['body' => 'Answer']);
        $this->admin();

        $this->delete("/admin/support/{$msg->public_id}")->assertRedirect('/admin/support');
        $this->assertSame(0, SupportMessage::query()->count());
        $this->assertSame(0, SupportReply::query()->count());
    }
}
