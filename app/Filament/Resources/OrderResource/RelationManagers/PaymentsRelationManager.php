<?php

namespace App\Filament\Resources\OrderResource\RelationManagers;

use App\Enums\PayMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Filament\Support\JalaliInput;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** پرداخت‌های سفارش: فقط سه حالت نقدی، چک، اقساط؛ هر دریافت‌شده خودکار در دفتر کل می‌نشیند. */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'پرداخت‌ها';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) User::current()?->isRole(Role::Admin, Role::Factory, Role::Sales);
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    private static function manager(): bool
    {
        return (bool) User::current()?->isManager();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('method')->label('نوع')->options(PayMethod::class)->required()->default('cash')->live(),
            TextInput::make('amount')->label('مبلغ')->numeric()->minValue(1)->required()->suffix('تومان'),
            Select::make('status')->label('وضعیت')->options(PaymentStatus::class)->required()->default('received')->live(),
            JalaliInput::make('paid_on')->label('تاریخ دریافت')->default(fn () => today()->toDateString())
                ->visible(fn (Get $get) => $get('status') === 'received'),
            JalaliInput::make('due_on')->label('سررسید')
                ->visible(fn (Get $get) => in_array($get('method'), ['cheque', 'installment'], true)),
            TextInput::make('cheque_no')->label('شماره چک')->maxLength(40)->visible(fn (Get $get) => $get('method') === 'cheque'),
            TextInput::make('bank')->label('بانک')->maxLength(60)->visible(fn (Get $get) => $get('method') === 'cheque'),
            TextInput::make('note')->label('توضیح')->maxLength(150)->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('method')->label('نوع')->badge(),
            TextColumn::make('amount')->label('مبلغ')->formatStateUsing(fn ($s) => Toman::fmt($s)),
            TextColumn::make('due_on')->label('سررسید')->formatStateUsing(fn ($s) => Jalali::date($s))
                ->color(fn (Payment $r) => $r->status === PaymentStatus::Pending && $r->due_on && $r->due_on->isPast() ? 'danger' : null),
            TextColumn::make('paid_on')->label('دریافت')->formatStateUsing(fn ($s) => Jalali::date($s)),
            TextColumn::make('status')->label('وضعیت')->badge(),
            TextColumn::make('cheque_no')->label('شماره چک')->toggleable(),
        ])->headerActions([
            CreateAction::make()->label('ثبت پرداخت')
                ->mutateDataUsing(function (array $data) {
                    $data['created_by'] = auth()->id();
                    if (($data['status'] ?? null) === 'received' && blank($data['paid_on'] ?? null)) {
                        $data['paid_on'] = today()->toDateString();
                    }

                    return $data;
                }),
            Action::make('installments')->label('ایجاد اقساط')->icon('heroicon-o-calendar-days')->color('gray')
                ->schema([
                    TextInput::make('count')->label('تعداد اقساط')->numeric()->minValue(2)->maxValue(36)->required()->default(3),
                    JalaliInput::make('first_due')->label('سررسید قسط اول')->required(),
                    TextInput::make('interval')->label('فاصله‌ی اقساط (روز)')->numeric()->minValue(1)->default(30)->required(),
                ])
                ->modalDescription('باقی‌مانده‌ی مبلغ سفارش (پس از کم کردن پرداخت‌های ثبت‌شده) به اقساط مساوی تقسیم می‌شود.')
                ->action(function (array $data) {
                    /** @var Order $order */
                    $order = $this->getOwnerRecord();
                    try {
                        $this->createInstallments($order, (int) $data['count'], (string) $data['first_due'], (int) $data['interval']);
                        Notification::make()->title('اقساط ساخته شد')->success()->send();
                    } catch (DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ])->recordActions([
            Action::make('markReceived')->label('دریافت شد')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Payment $r) => self::manager() && $r->status !== PaymentStatus::Received)
                ->requiresConfirmation()
                ->action(fn (Payment $r) => $r->update(['status' => PaymentStatus::Received, 'paid_on' => today()])),
            // فقط مدیر کل و کارخانه پرداخت ثبت‌شده را ویرایش یا حذف می‌کنند (فروشنده فقط ثبت می‌کند)
            EditAction::make()->visible(fn () => self::manager()),
            DeleteAction::make()->visible(fn () => self::manager()),
        ])->defaultSort('due_on');
    }

    private function createInstallments(Order $order, int $count, string $firstDue, int $interval): void
    {
        $remaining = (int) $order->total - (int) $order->payments()->where('status', '!=', PaymentStatus::Bounced->value)->sum('amount');
        if ($remaining <= 0) {
            throw new DomainException('مبلغی برای تقسیم باقی نمانده است.');
        }
        $start = \Illuminate\Support\Carbon::parse($firstDue);
        $each = intdiv($remaining, $count);
        for ($i = 0; $i < $count; $i++) {
            $order->payments()->create([
                'method' => PayMethod::Installment,
                'amount' => $i === $count - 1 ? $remaining - $each * ($count - 1) : $each,
                'due_on' => $start->copy()->addDays($interval * $i)->toDateString(),
                'status' => PaymentStatus::Pending,
                'created_by' => auth()->id(),
                'note' => 'قسط ' . Jalali::digits($i + 1) . ' از ' . Jalali::digits($count),
            ]);
        }
    }
}
