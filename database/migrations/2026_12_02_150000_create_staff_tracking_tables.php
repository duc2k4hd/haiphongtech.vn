<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Nhân sự chạy traffic
        Schema::create('st_personnel', function (Blueprint $table) {
            $table->id();
            $table->string('user_name', 255);
            $table->string('emp_code', 100)->index();
            $table->string('class_code', 100)->index();
            $table->string('team', 255)->index();
            $table->string('phone', 20)->default('')->index();
            $table->decimal('custom_rate', 15, 2)->nullable();
            $table->unsignedInteger('custom_daily_limit')->nullable();
            $table->string('bank_code', 50)->default('');
            $table->string('account_number', 100)->default('');
            $table->string('account_name', 200)->default('');
            $table->timestamps();

            $table->unique(['emp_code', 'class_code'], 'uniq_st_personnel_emp_class');
        });

        // 2. Tài khoản ngân hàng chuẩn hóa theo SĐT / Nhân sự
        Schema::create('st_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('emp_code', 100)->nullable()->index();
            $table->string('phone', 20)->default('')->index();
            $table->string('bank_code', 50);
            $table->string('bank_name', 150)->default('');
            $table->string('account_number', 100);
            $table->string('account_name', 200);
            $table->boolean('is_default')->default(true);
            $table->timestamps();
        });

        // 3. Nhiệm vụ phân công KPI
        Schema::create('st_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('created_by', 150)->default('');
            $table->enum('status', ['active', 'paused', 'ended'])->default('active')->index();
            $table->enum('period_type', ['day', 'week', 'month', 'year'])->default('month')->index();
            $table->string('period_value', 30)->index();
            $table->enum('assign_scope', ['general', 'specific'])->default('specific');
            $table->enum('target_type', ['team', 'class_code', 'emp_code'])->default('team');
            $table->text('target_value')->nullable();
            $table->enum('product_selection', [
                'all', 'category', 'custom',
                'random_all', 'random_category', 'random_custom', 'random_distribution',
                'phases',
            ])->default('all');
            $table->text('product_ids')->nullable();
            $table->text('category_ids')->nullable();
            $table->mediumText('allowed_paths')->nullable();
            $table->mediumText('all_historical_paths')->nullable();
            $table->json('phases_data')->nullable();
            $table->json('holidays')->nullable();
            $table->boolean('allow_sunday')->default(false);
            $table->boolean('allow_holiday')->default(false);
            $table->decimal('payout_rate', 15, 2)->nullable();
            $table->unsignedInteger('daily_links_limit')->default(10);
            $table->json('staff_limits')->nullable();
            $table->json('staff_rates')->nullable();
            $table->unsignedInteger('kpi_target')->default(1);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // 4. Snapshot lịch sử thay đổi quy tắc nhiệm vụ (chuẩn hóa thay cho wp_options serialized)
        Schema::create('st_assignment_rule_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('st_assignments')->cascadeOnDelete();
            $table->dateTime('effective_until')->index();
            $table->json('rule_payload');
            $table->timestamps();
        });

        // 5. Nhật ký phiên traffic chính
        Schema::create('st_traffic_logs', function (Blueprint $table) {
            $table->id();
            $table->string('session_id', 64)->index();
            $table->string('device_id', 64)->default('')->index();
            $table->unsignedBigInteger('assignment_id')->nullable()->index();
            $table->string('user_name', 255);
            $table->string('emp_code', 100)->index();
            $table->string('class_code', 100)->index();
            $table->string('team', 255)->index();
            $table->string('ip', 45)->default('')->index();
            $table->text('user_agent')->nullable();
            $table->string('device_type', 30)->default('desktop');
            $table->string('browser', 60)->default('Unknown');
            $table->text('url');
            $table->string('page_path', 512)->index();
            $table->text('referrer')->nullable();
            $table->text('initial_referrer')->nullable();
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedTinyInteger('max_scroll')->default(0);
            $table->boolean('is_valid')->default(false)->index();
            $table->string('invalid_reason', 100)->nullable();
            $table->timestamps();

            $table->index(['emp_code', 'is_valid', 'created_at'], 'idx_st_logs_emp_valid_time');
            $table->index(['device_id', 'is_valid', 'created_at'], 'idx_st_logs_dev_valid_time');
            $table->index(['ip', 'emp_code', 'created_at'], 'idx_st_logs_rate_limit');
        });

        // 6. Nhật ký chi tiết hành vi trong phiên
        Schema::create('st_behavior_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('traffic_log_id')->constrained('st_traffic_logs')->cascadeOnDelete();
            $table->string('emp_code', 100)->index();
            $table->string('event_type', 50);
            $table->json('event_data')->nullable();
            $table->unsignedInteger('offset_seconds')->default(0);
            $table->timestamp('event_time')->nullable();
        });

        // 7. Trạng thái hoàn thành ngày & duyệt thủ công
        Schema::create('st_daily_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('st_assignments')->cascadeOnDelete();
            $table->string('emp_code', 150)->index();
            $table->date('date')->index();
            $table->enum('status', ['pending', 'auto_completed', 'manual_completed', 'completed'])->default('pending');
            $table->unsignedInteger('locked_target')->default(0);
            $table->unsignedInteger('achieved')->default(0);
            $table->string('created_by', 150)->default('');
            $table->timestamps();

            $table->unique(['assignment_id', 'emp_code', 'date'], 'uniq_st_daily_assign_emp_date');
        });

        // 8. Trạng thái con trỏ xoay vòng (Round-Robin State)
        Schema::create('st_round_robin_state', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->unique()->constrained('st_assignments')->cascadeOnDelete();
            $table->unsignedInteger('current_cursor')->default(0);
            $table->string('last_item_id', 512)->nullable();
            $table->unsignedInteger('cycle_count')->default(0);
            $table->unsignedInteger('round_number')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // 9. Phân phối đường dẫn hàng ngày theo Round-Robin
        Schema::create('st_round_robin_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained('st_assignments')->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('emp_code', 100)->index();
            $table->json('allocated_paths');
            $table->timestamps();

            $table->unique(['assignment_id', 'date', 'emp_code'], 'uniq_st_rr_assign_date_emp');
        });

        // 10. Bảng tính hoa hồng / chi trả (Payouts)
        Schema::create('st_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('emp_code', 100)->index();
            $table->string('user_name', 255);
            $table->string('phone', 20)->default('')->index();
            $table->foreignId('assignment_id')->constrained('st_assignments')->cascadeOnDelete();
            $table->string('period_type', 20);
            $table->string('period_value', 30);
            $table->unsignedInteger('kpi_target')->default(0);
            $table->unsignedInteger('kpi_achieved')->default(0);
            $table->decimal('payout_rate', 15, 2)->default(0);
            $table->unsignedInteger('paid_achieved')->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->enum('status', ['unpaid', 'paid'])->default('unpaid')->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_paid_at')->nullable();
            $table->string('sepay_transaction_id', 150)->nullable()->index();
            $table->text('qr_code')->nullable();
            $table->timestamp('qr_expires_at')->nullable();
            $table->string('bidv_order_id', 150)->nullable()->index();
            $table->timestamps();

            $table->unique(['emp_code', 'assignment_id', 'period_value'], 'uniq_st_payout_emp_assign_period');
        });

        // 11. Ví nội bộ nhân sự
        Schema::create('st_wallets', function (Blueprint $table) {
            $table->id();
            $table->string('emp_code', 100)->unique();
            $table->decimal('available_balance', 15, 2)->default(0);
            $table->decimal('held_balance', 15, 2)->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        // 12. Sổ cái giao dịch ví (Idempotent Ledger)
        Schema::create('st_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('st_wallets')->cascadeOnDelete();
            $table->string('emp_code', 100)->index();
            $table->enum('transaction_type', [
                'task_reward',
                'manual_adjustment',
                'withdrawal_hold',
                'withdrawal_released',
                'withdrawal_completed',
            ]);
            $table->decimal('amount', 15, 2);
            $table->decimal('available_balance_after', 15, 2);
            $table->decimal('held_balance_after', 15, 2);
            $table->string('reference_type', 50);
            $table->string('reference_id', 120);
            $table->string('description', 500)->default('');
            $table->timestamps();

            $table->unique(['emp_code', 'transaction_type', 'reference_type', 'reference_id'], 'uniq_st_wallet_tx_idempotent');
        });

        // 13. Yêu cầu rút tiền & đối soát
        Schema::create('st_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('withdrawal_code', 40)->unique();
            $table->string('emp_code', 100)->index();
            $table->foreignId('wallet_id')->constrained('st_wallets')->cascadeOnDelete();
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('bank_code', 50)->default('');
            $table->string('bank_name', 150)->default('');
            $table->string('account_number', 100)->default('');
            $table->string('account_name', 200)->default('');
            $table->enum('status', [
                'pending_approval',
                'approved',
                'processing',
                'paid',
                'rejected',
                'cancelled',
                'failed',
                'reconciliation_required',
            ])->default('pending_approval')->index();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('approved_by', 150)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejected_by', 150)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->string('sepay_transaction_id', 150)->nullable()->unique();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('st_withdrawals');
        Schema::dropIfExists('st_wallet_transactions');
        Schema::dropIfExists('st_wallets');
        Schema::dropIfExists('st_payouts');
        Schema::dropIfExists('st_round_robin_allocations');
        Schema::dropIfExists('st_round_robin_state');
        Schema::dropIfExists('st_daily_completions');
        Schema::dropIfExists('st_behavior_logs');
        Schema::dropIfExists('st_traffic_logs');
        Schema::dropIfExists('st_assignment_rule_snapshots');
        Schema::dropIfExists('st_assignments');
        Schema::dropIfExists('st_bank_accounts');
        Schema::dropIfExists('st_personnel');
    }
};
