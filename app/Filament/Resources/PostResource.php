<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\PostResource\Pages;
use App\Filament\Support\GuardedResource;
use App\Models\Post;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** مقالات مجله‌ی سایت و سئوی آن‌ها؛ فقط مدیر کل. */
class PostResource extends GuardedResource
{
    protected static ?string $model = Post::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static string|\UnitEnum|null $navigationGroup = 'مدیریت';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'مقاله';

    protected static ?string $pluralModelLabel = 'مقاله‌های سایت';

    protected static function viewRoles(): array
    {
        return [Role::Admin];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('عنوان')->required()->maxLength(200)->columnSpanFull(),
            TextInput::make('slug')->label('نشانی (slug لاتین)')->maxLength(150)->unique(ignoreRecord: true)->extraInputAttributes(['dir' => 'ltr']),
            TextInput::make('published_text')->label('تاریخ انتشار (شمسی)')->maxLength(20)->placeholder('۱۴۰۵/۰۹/۲۷'),
            Textarea::make('excerpt')->label('چکیده')->rows(2)->columnSpanFull(),
            Textarea::make('body')->label('متن مقاله')->rows(14)->columnSpanFull()->helperText('پاراگراف‌ها را با یک خط خالی جدا کنید؛ تیتر با «## ».'),
            TextInput::make('seo_title')->label('عنوان سئو')->maxLength(160),
            Textarea::make('seo_desc')->label('توضیح سئو (متا)')->rows(2)->maxLength(300),
            Toggle::make('active')->label('منتشر شده در سایت')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('عنوان')->searchable()->wrap(),
            TextColumn::make('published_text')->label('تاریخ'),
            TextColumn::make('active')->label('وضعیت')->badge()->formatStateUsing(fn ($s) => $s ? 'منتشر' : 'پیش‌نویس')->color(fn ($s) => $s ? 'success' : 'gray'),
        ])->recordActions([EditAction::make()->modalWidth('5xl'), DeleteAction::make()])->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePosts::route('/')];
    }
}
