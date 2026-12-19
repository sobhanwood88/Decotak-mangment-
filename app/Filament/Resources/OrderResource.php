<?php

namespace App\Filament\Resources;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PayMethod;
use App\Enums\Priority;
use App\Enums\Role;
use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Resources\OrderResource\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\OrderResource\RelationManagers\StatusLogsRelationManager;
use App\Filament\Support\GuardedResource;
use App\Filament\Support\JalaliInput;
use App\Filament\Support\OrderActions;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Jalali;
use App\Support\Toman;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class OrderResource extends GuardedResource
{
    protected static ?string $model = Order::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string|\UnitEnum|null $navigationGroup = 'فروش';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'سفارش';

    protected static ?string $pluralModelLabel = 'سفارش‌ها و فاکتورها';

    /** مدیر تولید عمداً اینجا نیست: او فقط «صف تولید» را می‌بیند که قیمت و مالی ندارد */
    protected static function viewRoles(): array
    {
        return [Role::Admin, Role::Factory, Role::Sales];
    }

    /** مدیر کل و کارخانه هر سفارشی را؛ مدیر فروش فقط سفارش خودش را تا پیش از شروع تولید */
    public static function canEdit(Model $record): bool
    {
        $u = User::current();
        if (! $u || ! $u->active) {
            return false;
        }
        if ($u->isManager()) {
            return true;
        }

        return $u->isRole(Role::Sales) && $record->sales_user_id === $u->id && $record->status->value <= OrderStatus::Confirmed->value;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->visibleTo(User::current())
            ->with(['customer', 'salesUser'])
            ->withSum(['payments as paid_sum' => fn ($q) => $q->where('status', 'received')], 'amount');
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class, StatusLogsRelationManager::class];
    }

    public static function form(Schema $schema): Schema
    {
        $manager = fn () => (bool) User::current()?->isManager();

        return $schema->components([
            Hidden::make('lock_version')->hiddenOn('create'),
            Section::make('زمان‌ها')->columns(3)->hiddenOn('create')->schema([
                TextInput::make('created_view')->label('ثبت سفارش')->disabled()->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $c, ?Model $record) => $c->state($record ? Jalali::digits(Jalali::dateTime($record->created_at)) : null)),
                TextInput::make('updated_view')->label('آخرین تغییر')->disabled()->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $c, ?Model $record) => $c->state($record ? Jalali::digits(Jalali::dateTime($record->updated_at)) : null)),
                TextInput::make('stage_view')->label('مرحله‌ی فعلی')->disabled()->dehydrated(false)
                    ->afterStateHydrated(fn (TextInput $c, ?Model $record) => $c->state($record?->status->getLabel())),
            ]),
            Section::make('مشخصات سفارش')->columns(2)->schema([
                TextInput::make('number')->label('شماره فاکتور')->required()->maxLength(40)->unique(ignoreRecord: true)
                    ->default(fn () => Order::nextNumber())->helperText('خودکار پر می‌شود؛ می‌توانید شماره‌ی دستی بنویسید.'),
                Select::make('source')->label('منبع فروش')->options(OrderSource::class)->required()
                    ->default(fn () => User::current()?->isRole(Role::Sales) ? 'showroom' : null),
                Select::make('customer_id')->label('مشتری')->required()->searchable()
                    ->options(fn () => Customer::query()->visibleTo(User::current())->orderBy('name')->limit(100)->pluck('name', 'id')->all())
                    ->getSearchResultsUsing(fn (string $search) => Customer::query()->visibleTo(User::current())
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                        ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Customer::find($value)?->name)
                    // سمت سرور: مدیر فروش فقط مشتری‌های خودش را می‌تواند انتخاب کند، حتی با دستکاری درخواست
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        if ($value && ! Customer::query()->visibleTo(User::current())->whereKey($value)->exists()) {
                            $fail('این مشتری برای شما قابل دسترس نیست.');
                        }
                    })
                    ->createOptionForm([
                        TextInput::make('name')->label('نام')->required()->maxLength(120),
                        TextInput::make('phone')->label('موبایل')->tel()->unique('customers', 'phone'),
                    ])
                    ->createOptionUsing(fn (array $data) => Customer::create($data + [
                        'assigned_user_id' => User::current()?->isRole(Role::Sales) ? User::current()->id : null,
                    ])->getKey()),
                JalaliInput::make('due_on')->label('تاریخ تحویل تقریبی'),
                Select::make('priority')->label('اولویت')->options(Priority::class)->default('normal')->required(),
                Toggle::make('flagged')->label('نشان‌گذاری (مارک)')->inline(false),
            ]),
            Section::make('اقلام')->schema([
                Repeater::make('items')->relationship()->label('')->minItems(1)->defaultItems(1)->addActionLabel('افزودن قلم')
                    ->columns(4)->schema([
                        Select::make('product_id')->label('محصول')->searchable()->live()
                            ->options(fn () => Product::where('active', true)->orderBy('name')->pluck('name', 'id'))
                            ->afterStateUpdated(function ($state, Set $set) {
                                if ($p = Product::find($state)) {
                                    $set('name', $p->name);
                                    $set('unit_price', $p->price);
                                }
                            }),
                        TextInput::make('name')->label('شرح')->required()->maxLength(200),
                        TextInput::make('qty')->label('تعداد')->numeric()->minValue(1)->default(1)->required(),
                        TextInput::make('unit_price')->label('قیمت واحد')->numeric()->minValue(0)->required()->suffix('تومان'),
                    ]),
            ]),
            Section::make('مبلغ و پرداخت')->columns(3)->schema([
                TextInput::make('discount')->label('تخفیف')->numeric()->minValue(0)->default(0)->suffix('تومان'),
                TextInput::make('shipping')->label('هزینه‌ی ارسال')->numeric()->minValue(0)->default(0)->suffix('تومان'),
                Select::make('pay_method')->label('روش پرداخت مشتری')->options(PayMethod::class)->default('cash')->required()
                    ->helperText('جزئیات چک یا اقساط بعد از ذخیره در برگه‌ی «پرداخت‌ها» ثبت می‌شود.'),
            ]),
            Section::make('ارجاع')->columns(2)->visible($manager)->schema([
                Select::make('sales_user_id')->label('مسئول فروش')
                    ->options(fn () => User::where('role', Role::Sales->value)->where('active', true)->pluck('name', 'id'))->searchable(),
                Select::make('production_user_id')->label('مسئول تولید')
                    ->options(fn () => User::where('role', Role::Production->value)->where('active', true)->pluck('name', 'id'))->searchable(),
            ]),
            Section::make('تحویل و توضیحات')->columns(2)->schema([
                Textarea::make('delivery_address')->label('نشانی تحویل')->rows(2),
                Textarea::make('note')->label('توضیحات سفارش')->rows(2),
                TextInput::make('tracking_code')->label('کد رهگیری')->maxLength(60)->visible($manager),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $statuses = collect(OrderStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->getLabel()])->all();

        return $table->columns([
            TextColumn::make('number')->label('فاکتور')->searchable()->copyable()->weight('bold'),
            TextColumn::make('created_at')->label('ثبت (تاریخ و ساعت)')->formatStateUsing(fn ($s) => Jalali::digits(Jalali::dateTime($s)))->sortable(),
            TextColumn::make('source')->label('منبع')->badge(),
            TextColumn::make('customer.name')->label('مشتری')->searchable(),
            TextColumn::make('status')->label('مرحله')->badge(),
            TextColumn::make('priority')->label('اولویت')->badge()->toggleable(),
            IconColumn::make('flagged')->label('مارک')->boolean()->trueIcon('heroicon-s-star')->falseIcon('')->trueColor('warning')->toggleable(),
            TextColumn::make('due_on')->label('تحویل')->formatStateUsing(fn ($s) => Jalali::date($s))
                ->color(fn (Order $r) => $r->isOverdue() ? 'danger' : null)->sortable(),
            TextColumn::make('total')->label('مبلغ')->formatStateUsing(fn ($s) => Toman::fmt($s))->sortable(),
            TextColumn::make('paid_sum')->label('دریافتی')->formatStateUsing(fn ($s) => Toman::fmt((int) $s))->toggleable(),
            TextColumn::make('balance')->label('مانده')->state(fn (Order $r) => $r->total - (int) $r->paid_sum)
                ->formatStateUsing(fn ($s) => Toman::fmt($s))->color(fn ($state) => $state > 0 ? 'warning' : 'success'),
            TextColumn::make('updated_at')->label('آخرین تغییر')->formatStateUsing(fn ($s) => Jalali::digits(Jalali::dateTime($s)))->sortable()->toggleable(),
            TextColumn::make('salesUser.name')->label('فروشنده')->visible(fn () => (bool) User::current()?->isManager())->toggleable(),
        ])->filters([
            SelectFilter::make('status')->label('مرحله')->options($statuses),
            SelectFilter::make('source')->label('منبع')->options(OrderSource::class),
            SelectFilter::make('priority')->label('اولویت')->options(Priority::class),
        ])->recordActions([
            EditAction::make(),
            OrderActions::advance(),
            OrderActions::approveQuality(),
            OrderActions::rejectQuality(),
            OrderActions::manualSms(),
        ])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
