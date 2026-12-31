<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\IdeaBank\IdeaDealPaperwork;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\SellerBankAccount;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S59 Minutes of 30 Dec: the paperwork of an idea sale, and HQ's document checks. */
class IdeaDealPaperworkTest extends TestCase
{
    use RefreshDatabase;

    private const BANK = ['bank_holder' => 'Abhishek K', 'bank_name' => 'Capitec', 'bank_account' => '1234567890', 'bank_branch' => '470010', 'bank_type' => 'Savings'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4 '.$name);
    }

    public function test_the_seller_gives_bank_details_once_and_they_are_filled_in_next_time(): void
    {
        $seller = User::factory()->create();
        $make = fn (string $slug) => Idea::create(['owner_id' => $seller->id, 'slug' => $slug, 'title' => 'Idea '.$slug, 'teaser' => str_repeat('A clear teaser. ', 4),
            'body' => str_repeat('How it works. ', 40), 'sector' => 'agriculture', 'deal' => 'sale', 'asking_price' => 5000, 'status' => 'draft']);
        $first = $make('first');
        $this->actingAs($seller)->post(route('ventures.ideas.register', $first), ['ownership' => 'own', 'declare' => true])
            ->assertSessionHasErrors(['bank_holder', 'bank_account', 'bank_branch']);
        $this->actingAs($seller)->post(route('ventures.ideas.register', $first), ['ownership' => 'own', 'declare' => true, ...self::BANK, 'bank_branch' => '12'])
            ->assertSessionHasErrors(['bank_branch' => 'A branch code is 6 digits.']);
        $this->actingAs($seller)->post(route('ventures.ideas.register', $first), ['ownership' => 'own', 'declare' => true, ...self::BANK])->assertSessionHasNoErrors();
        $account = SellerBankAccount::where('user_id', $seller->id)->firstOrFail();
        $this->assertSame('1234567890', $account->bank['account']);
        $this->assertStringNotContainsString('1234567890', (string) $account->getRawOriginal('bank'));

        // Next idea: filled in, account number masked; leaving it empty keeps it.
        $second = $make('second');
        $this->actingAs($seller)->get('/ideas/second')->assertInertia(fn (Assert $p) => $p->where('bankAccount.holder', 'Abhishek K')->where('bankAccount.masked', 'Capitec ••••7890')->missing('bankAccount.account'));
        $this->actingAs($seller)->post(route('ventures.ideas.register', $second), ['ownership' => 'own', 'declare' => true, ...self::BANK, 'bank_account' => '', 'bank_name' => 'Capitec Bank'])
            ->assertSessionHasNoErrors();
        $this->assertSame('1234567890', $account->fresh()?->bank['account']);
        $this->assertSame('Capitec Bank', $account->fresh()?->bank['bank']);
    }

    public function test_proof_receipt_payout_slip_invoice_and_certificate_reach_the_right_people(): void
    {
        $seller = User::factory()->create(['name' => 'Abhishek']);
        $buyer = User::factory()->create(['name' => 'Surbhi']);
        $other = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        SellerBankAccount::create(['user_id' => $seller->id, 'bank' => ['holder' => 'Abhishek K', 'bank' => 'Capitec', 'account' => '1234567890', 'branch' => '470010', 'type' => 'Savings']]);
        $idea = Idea::create(['owner_id' => $seller->id, 'slug' => 'abhi', 'title' => 'Abhishek Idea', 'teaser' => str_repeat('Farming tips. ', 4), 'body' => str_repeat('How. ', 50),
            'sector' => 'agriculture', 'deal' => 'sale', 'asking_price' => 5000, 'status' => 'listed', 'registered_at' => now()]);
        $offer = IdeaOffer::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'deal' => 'sale', 'amount' => 5000, 'status' => 'concluded', 'concluded_at' => now(),
            'commission_percent' => 10, 'commission_amount' => 500, 'escrow_reference' => 'GE-IDEA-000001']);
        // At signing the seller's account is copied onto the deal (IdeaBank::onSigned calls this).
        IdeaDealPaperwork::snapshotBank($offer);
        $offer->refresh();
        $this->assertSame('concluded', $offer->status);
        $this->assertSame('1234567890', $offer->seller_bank['account'] ?? null);

        $this->actingAs($buyer)->post(route('ventures.idea-offers.paid', $offer), ['proof' => $this->pdf('pop.pdf')])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/admin/escrow')->assertInertia(fn (Assert $p) => $p->where('ideaSales.0.proof', '/idea-offers/'.$offer->id.'/files/proof')->where('ideaSales.0.payTo', null));
        $this->actingAs($seller)->get('/idea-offers/'.$offer->id.'/files/proof')->assertForbidden();
        $this->actingAs($admin)->get('/idea-offers/'.$offer->id.'/files/proof')->assertOk();

        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'received', 'note' => 'TS-1'])->assertSessionHasErrors('receipt');
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'received', 'note' => 'TS-1', 'receipt' => $this->pdf('receipt.pdf')])
            ->assertSessionHasNoErrors();
        $offer->refresh();
        $this->assertSame('transferred', $offer->status);
        $this->assertSame('GE-IDEA-'.str_pad((string) $offer->id, 6, '0', STR_PAD_LEFT), $offer->invoice_number);
        $this->assertNotNull($offer->certificate_code);

        // Both sides open the invoice, the certificate and HQ's receipt; nobody else can.
        foreach ([$buyer, $seller, $admin] as $who) {
            foreach (['invoice', 'certificate', 'receipt'] as $kind) {
                $this->actingAs($who)->get('/idea-offers/'.$offer->id.'/files/'.$kind)->assertOk();
            }
        }
        $this->assertStringStartsWith('%PDF', (string) $this->actingAs($buyer)->get('/idea-offers/'.$offer->id.'/files/invoice')->getContent());
        $this->actingAs($other)->get('/idea-offers/'.$offer->id.'/files/invoice')->assertForbidden();
        $this->actingAs($buyer)->get('/idea-offers/'.$offer->id)->assertInertia(fn (Assert $p) => $p->has('offer.escrow.files.invoice')->has('offer.escrow.files.certificate')
            ->missing('offer.escrow.files.payout')->where('offer.escrow.paidTo', null));

        // HQ pays the seller with a slip the seller can see (not the buyer); the full account shows only to HQ at this step.
        $this->actingAs($admin)->get('/admin/escrow')->assertInertia(fn (Assert $p) => $p->where('ideaSales.0.step', 'released')->where('ideaSales.0.payTo.account', '1234567890'));
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'released', 'note' => 'EFT 77', 'receipt' => $this->pdf('slip.pdf')])->assertSessionHasNoErrors();
        $this->actingAs($seller)->get('/idea-offers/'.$offer->id.'/files/payout')->assertOk();
        $this->actingAs($buyer)->get('/idea-offers/'.$offer->id.'/files/payout')->assertForbidden();
        $this->actingAs($seller)->get('/idea-offers/'.$offer->id)->assertInertia(fn (Assert $p) => $p->where('offer.escrow.paidTo', 'Capitec ••••7890'));

        // The certificate can be checked by anyone, without names.
        $this->get('/idea-deals/verify/'.$offer->certificate_code)->assertInertia(fn (Assert $p) => $p->component('public/idea-deal-verify')->where('deal.idea', 'Abhishek Idea'));
        $this->get('/idea-deals/verify/TC-NOPE1234')->assertInertia(fn (Assert $p) => $p->where('deal', null));
    }

    public function test_hq_checks_each_venture_document_and_the_founder_sees_the_result(): void
    {
        $founder = User::factory()->create(['active_role' => 'founder']);
        $founder->assignRole('founder');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Abhi venture', 'tagline' => 'Agriculture venture',
            'description' => 'Cold rooms for farmers in small towns.', 'legal_name' => 'Abhi company', 'cipc_number' => '2021/123457/07', 'stage' => 'idea'])->assertSessionHasNoErrors();
        $venture = Venture::where('name', 'Abhi venture')->firstOrFail();
        $folder = $venture->folders()->orderBy('position')->firstOrFail();
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => $this->pdf('cipc.pdf'), 'folder_id' => $folder->id]);
        $this->fillRequiredFolders($venture);
        $this->actingAs($founder)->post(route('ventures.submit', $venture));
        $review = VentureReview::where('venture_id', $venture->id)->firstOrFail();
        $document = $venture->documents()->where('folder_id', $folder->id)->firstOrFail();
        // S66 Staff see the waiting venture on their Ventures page, opening its review.
        $this->actingAs($moderator)->get('/ventures')->assertInertia(fn (Assert $p) => $p->where('hqWaiting.0.review', $review->id)->where('hqWaiting.0.name', 'Abhi venture'));

        $this->actingAs($moderator)->get('/admin/reviews/'.$review->id)->assertInertia(fn (Assert $p) => $p->where('company.cipc', '2021/123457/07')->has('documents', 4)->where('documents.0.status', null));
        $this->actingAs($moderator)->post(route('ventures.admin.reviews.document', [$review, $document]), ['status' => 'resubmit'])->assertSessionHasErrors('note');
        $this->actingAs($moderator)->post(route('ventures.admin.reviews.document', [$review, $document]), ['status' => 'resubmit', 'note' => 'This is not the CIPC certificate.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $founder->id, 'action_url' => '/ventures/'.$venture->slug.'/setup/documents']);
        $this->actingAs($founder)->get('/ventures/'.$venture->slug.'/setup/documents')->assertInertia(fn (Assert $p) => $p->where('venture.folders.0.documents.0.review', 'resubmit')
            ->where('venture.folders.0.documents.0.reviewNote', 'This is not the CIPC certificate.'));
        $this->actingAs($moderator)->post(route('ventures.admin.reviews.document', [$review, $document]), ['status' => 'verified'])->assertSessionHas('status', 'Document verified.');
        $this->assertSame('verified', $document->fresh()?->review_status);
    }

    public function test_ventures_sent_before_the_fix_reach_hqs_queue(): void
    {
        $founder = User::factory()->create();
        User::factory()->create()->assignRole('admin');
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Old one', 'slug' => 'old-one', 'status' => VentureStatus::InReview, 'submitted_at' => now()]);
        $migration = require base_path('app/Modules/Ventures/Database/Migrations/2027_03_06_091000_review_ventures_already_submitted.php');
        $migration->up();
        $this->assertSame(1, VentureReview::where('venture_id', $venture->id)->count());
        $migration->up();
        $this->assertSame(1, VentureReview::where('venture_id', $venture->id)->count());
    }
}
