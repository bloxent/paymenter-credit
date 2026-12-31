<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        foreach ([
            'bxcredit_low' => ['Your credit will not last', "# Your credit will not last\n\nYou have **{{ \$has }}**. On {{ \$day }} you need **{{ \$needs }}** for your services.\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ route('account.credits') }}\">\nTop up\n</a>\n</div>", 'You have {{ $has }} and need {{ $needs }} on {{ $day }}.', '{{ route("account.credits") }}', 'Tell me when my credit will not last'],
            'bxcredit_card' => ['Your gift card is ready', "# Your gift card is ready\n\nThank you. The code waits in your wallet. Whoever has the code can use it, so give it only to the person it is for.\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ route('bxcredit.wallet') }}\">\nOpen the wallet\n</a>\n</div>", 'The code waits in your wallet.', '{{ route("bxcredit.wallet") }}', 'Tell me when a gift card is ready'],
        ] as $key => [$subject, $body, $short, $url, $ask]) {
            $one = NotificationTemplate::firstOrNew(['key' => $key]);
            $one->forceFill(['subject' => $subject, 'body' => $body, 'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => $subject, 'in_app_body' => $short, 'in_app_url' => $url, 'edit_preference_message' => $ask])->save();
        }
        Schema::create('ext_bloxent_credit_moves', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('currency_code', 3)->nullable();
            $table->decimal('amount', 17, 2)->default(0);
            $table->decimal('balance', 17, 2)->nullable();
            $table->integer('points')->default(0);
            $table->string('kind', 20);
            $table->string('once', 120)->nullable()->unique();
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->unsignedBigInteger('by')->nullable();
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'kind']);
        });
        Schema::create('ext_bloxent_credit_cards', function (Blueprint $table): void {
            $table->id();
            $table->text('code');
            $table->string('print', 64)->unique();
            $table->string('tail', 4);
            $table->decimal('amount', 17, 2);
            $table->string('currency_code', 3);
            $table->unsignedInteger('uses')->default(1);
            $table->unsignedInteger('used')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('invoice_item_id')->nullable()->index();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_credit_bonuses', function (Blueprint $table): void {
            $table->id();
            $table->string('currency_code', 3);
            $table->decimal('from_amount', 17, 2);
            $table->string('kind', 10)->default('percent');
            $table->decimal('value', 17, 2);
            $table->decimal('most', 17, 2)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('first_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_credit_warned', function (Blueprint $table): void {
            $table->unsignedBigInteger('service_id');
            $table->date('ends');
            $table->primary(['service_id', 'ends']);
        });
    }

    public function down(): void
    {
        NotificationTemplate::whereIn('key', ['bxcredit_low', 'bxcredit_card'])->delete();
        foreach (['warned', 'bonuses', 'cards', 'moves'] as $one) {
            Schema::dropIfExists("ext_bloxent_credit_$one");
        }
    }
};
