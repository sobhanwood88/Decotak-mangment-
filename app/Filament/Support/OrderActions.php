<?php

namespace App\Filament\Support;

use App\Enums\OrderStatus;
use App\Enums\Priority;
use App\Enums\Role;
use App\Exceptions\StaleRecordException;
use App\Models\Material;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderWorkflow;
use App\Services\SmsService;
use App\Services\StockService;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

class OrderActions
{
    private static function run(Closure $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (DomainException|StaleRecordException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    private static function qcRole(): bool
    {
        return (bool) User::current()?->isRole(Role::Admin, Role::Factory, Role::Production, Role::Qc);
    }

    /** مدیر تولید سفارشِ بدون مسئول را برمی‌دارد؛ از آن به بعد فقط خودش (و مدیران) روی آن کار می‌کنند */
    public static function claim(): Action
    {
        return Action::make('claim')
            ->label('برداشتن سفارش')
            ->icon('heroicon-o-hand-raised')
            ->color('success')
            ->visible(fn (Order $record) => ($u = User::current()) && $u->isRole(Role::Production) && $record->production_user_id === null)
            ->requiresConfirmation()
            ->action(function (Order $record) {
                $n = Order::whereKey($record->id)->whereNull('production_user_id')->update(['production_user_id' => User::current()->id]);
                Notification::make()->title($n ? 'سفارش به شما سپرده شد' : 'این سفارش را همکار دیگری برداشته است')->{$n ? 'success' : 'warning'}()->send();
            });
    }

    public static function advance(): Action
    {
        return Action::make('advance')
            ->label(fn (Order $record) => match ($record->status) {
                OrderStatus::Registered => 'تأیید سفارش و شروع روند',
                OrderStatus::Warehouse => 'تأیید آماده تحویل (ارسال)',
                OrderStatus::Shipping => 'تأیید تحویل به مشتری',
                default => 'مرحله بعد: ' . ($record->status->next()?->getLabel() ?? ''),
            })
            ->icon('heroicon-o-arrow-left-circle')
            ->color('primary')
            ->visible(fn (Order $record) => ($u = User::current()) && $record->status !== OrderStatus::QualityControl && OrderWorkflow::canAdvance($record, $u))
            ->requiresConfirmation()
            ->after(fn ($livewire) => method_exists($livewire, 'refreshAfterAction') ? $livewire->refreshAfterAction() : null)
            ->action(fn (Order $record) => self::run(
                fn () => OrderWorkflow::advance($record, User::current(), $record->status),
                'سفارش ' . $record->number . ' به مرحله‌ی بعد رفت',
            ));
    }

    public static function approveQuality(): Action
    {
        return Action::make('approveQuality')
            ->label('تأیید کیفی')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Order $record) => $record->status === OrderStatus::QualityControl && self::qcRole())
            ->requiresConfirmation()
            ->modalDescription('با تأیید کیفی، سفارش وارد بسته‌بندی می‌شود و پیامک به مشتری ارسال می‌شود.')
            ->after(fn ($livewire) => method_exists($livewire, 'refreshAfterAction') ? $livewire->refreshAfterAction() : null)
            ->action(fn (Order $record) => self::run(
                fn () => OrderWorkflow::approveQuality($record, User::current(), $record->status),
                'کنترل کیفیت تأیید شد',
            ));
    }

    public static function rejectQuality(): Action
    {
        return Action::make('rejectQuality')
            ->label('رد کیفی (بازکاری)')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Order $record) => $record->status === OrderStatus::QualityControl && self::qcRole())
            ->schema([Textarea::make('reason')->label('دلیل رد')->required()->maxLength(300)])
            ->after(fn ($livewire) => method_exists($livewire, 'refreshAfterAction') ? $livewire->refreshAfterAction() : null)
            ->action(fn (Order $record, array $data) => self::run(
                fn () => OrderWorkflow::rejectQuality($record, User::current(), $data['reason'], $record->status),
                'سفارش برای بازکاری به تولید برگشت',
            ));
    }

    public static function toggleFlag(): Action
    {
        return Action::make('toggleFlag')
            ->label(fn (Order $record) => $record->flagged ? 'برداشتن نشان' : 'نشان‌گذاری')
            ->icon('heroicon-o-star')
            ->color('warning')
            ->visible(fn (Order $record) => ($u = User::current()) && OrderWorkflow::canTouch($record, $u) && $u->isRole(Role::Admin, Role::Factory, Role::Production))
            ->action(function (Order $record) {
                $record->update(['flagged' => ! $record->flagged]);
                Notification::make()->title($record->flagged ? 'سفارش نشان‌دار شد' : 'نشان برداشته شد')->success()->send();
            });
    }

    public static function setPriority(): Action
    {
        return Action::make('setPriority')
            ->label('اولویت')
            ->icon('heroicon-o-flag')
            ->color('gray')
            ->visible(fn (Order $record) => ($u = User::current()) && OrderWorkflow::canTouch($record, $u) && $u->isRole(Role::Admin, Role::Factory, Role::Production))
            ->fillForm(fn (Order $record) => ['priority' => $record->priority->value])
            ->schema([Select::make('priority')->label('اولویت سفارش')->options(Priority::class)->required()])
            ->action(function (Order $record, array $data) {
                $record->update(['priority' => $data['priority']]);
                Notification::make()->title('اولویت ثبت شد')->success()->send();
            });
    }

    public static function consumeMaterial(): Action
    {
        return Action::make('consumeMaterial')
            ->label('ثبت مصرف مواد')
            ->icon('heroicon-o-beaker')
            ->color('gray')
            ->visible(fn (Order $record) => ($u = User::current()) && OrderWorkflow::canTouch($record, $u)
                && $u->isRole(Role::Admin, Role::Factory, Role::Production)
                && $record->status->value >= OrderStatus::Confirmed->value && $record->status->value <= OrderStatus::Warehouse->value)
            ->schema([
                Select::make('material_id')->label('ماده')->options(fn () => Material::orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                TextInput::make('qty')->label('مقدار مصرف')->numeric()->minValue(0.001)->required(),
                TextInput::make('note')->label('توضیح')->maxLength(150),
            ])
            ->action(fn (Order $record, array $data) => self::run(
                fn () => StockService::move(Material::findOrFail($data['material_id']), 'out', (float) $data['qty'], 'production', $record, $data['note'] ?? null),
                'مصرف ماده ثبت و از انبار کم شد',
            ));
    }

    /** مسئول ارسال کد رهگیری را ثبت می‌کند (کد رهگیری مشتری هیچ جزئیات داخلی کارخانه را نشان نمی‌دهد) */
    public static function setTracking(): Action
    {
        return Action::make('setTracking')
            ->label('کد رهگیری ارسال')
            ->icon('heroicon-o-truck')
            ->color('gray')
            ->visible(fn (Order $record) => ($u = User::current()) && $u->isRole(Role::Admin, Role::Factory, Role::Shipping)
                && OrderWorkflow::canTouch($record, $u) && $record->status->value >= OrderStatus::Warehouse->value)
            ->fillForm(fn (Order $record) => ['tracking_code' => $record->tracking_code])
            ->schema([TextInput::make('tracking_code')->label('کد رهگیری')->required()->maxLength(60)])
            ->action(function (Order $record, array $data) {
                $record->update(['tracking_code' => $data['tracking_code']]);
                Notification::make()->title('کد رهگیری ثبت شد')->success()->send();
            });
    }

    public static function manualSms(): Action
    {
        return Action::make('manualSms')
            ->label('ارسال پیامک')
            ->icon('heroicon-o-chat-bubble-left-right')
            ->color('info')
            ->visible(fn () => (bool) User::current()?->isRole(Role::Admin, Role::Factory, Role::Sales))
            ->schema([Textarea::make('text')->label('متن پیامک')->required()->maxLength(300)->rows(3)])
            ->action(function (Order $record, array $data) {
                $log = SmsService::send($record->customer?->phone, $data['text'], null, $record);
                $n = Notification::make()->title(match ($log->status) {
                    'sent' => 'پیامک ارسال شد',
                    'skipped' => 'ارسال نشد: ' . $log->detail,
                    default => 'ارسال ناموفق: ' . $log->detail,
                });
                $log->status === 'sent' ? $n->success() : $n->warning();
                $n->send();
            });
    }
}
