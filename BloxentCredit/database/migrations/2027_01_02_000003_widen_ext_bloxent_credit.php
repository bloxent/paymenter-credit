<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        NotificationTemplate::firstOrNew(['key' => 'bxcredit_pot'])->forceFill([
            'subject' => 'Somebody helped you', 'body' => "# Somebody helped you\n\n**{{ \$name }}** gave **{{ \$amount }}** for {{ \$title }}. It is in your credit now.\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ route('bxcredit.wallet') }}\">\nOpen the wallet\n</a>\n</div>",
            'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => 'Somebody helped you', 'in_app_body' => '{{ $name }} gave {{ $amount }}.', 'in_app_url' => '{{ route("bxcredit.wallet") }}', 'edit_preference_message' => 'Tell me when somebody pays for my server',
        ])->save();
        Schema::table('ext_bloxent_credit_cards', function (Blueprint $table): void {
            $table->string('kind', 10)->default('credit')->after('id');
            $table->unsignedInteger('days')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->json('products')->nullable();
            $table->boolean('same_price')->default(false);
        });
        Schema::create('ext_bloxent_credit_presents', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->foreignId('card_id')->nullable()->constrained('ext_bloxent_credit_cards')->nullOnDelete();
            $table->decimal('amount', 17, 2);
            $table->string('currency_code', 3);
            $table->string('name', 80);
            $table->string('email', 190)->nullable();
            $table->string('from', 80);
            $table->string('message', 500)->nullable();
            $table->string('language', 10)->nullable();
            $table->date('send_on')->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ext_bloxent_credit_pots', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('service_id')->nullable()->unique();
            $table->string('title', 120);
            $table->text('text')->nullable();
            $table->string('currency_code', 3);
            $table->decimal('goal', 17, 2)->nullable();
            $table->boolean('monthly')->default(false);
            $table->json('amounts')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_on')->default(true);
            $table->boolean('is_blocked')->default(false);
            $table->boolean('in_menu')->default(false);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_credit_gifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pot_id')->constrained('ext_bloxent_credit_pots')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->decimal('amount', 17, 2);
            $table->decimal('back', 17, 2)->default(0);
            $table->string('name', 80)->nullable();
            $table->string('message', 300)->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['pot_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        NotificationTemplate::where('key', 'bxcredit_pot')->delete();
        foreach (['gifts', 'pots', 'presents'] as $one) {
            Schema::dropIfExists("ext_bloxent_credit_$one");
        }
        if (Schema::hasColumn('ext_bloxent_credit_cards', 'kind')) {
            Schema::table('ext_bloxent_credit_cards', fn (Blueprint $table) => $table->dropColumn(['kind', 'days', 'product_id', 'plan_id', 'products', 'same_price']));
        }
    }
};
