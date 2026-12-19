<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->string('slug')->nullable();
            $t->unsignedInteger('lead_days')->nullable();      // مدت ساخت (روز)
            $t->string('dimensions')->nullable();
            $t->string('material')->nullable();
            $t->string('color')->nullable();
            $t->string('age_group')->default('adult');          // adult | kid | teen ...
            $t->string('seo_title')->nullable();
            $t->text('seo_desc')->nullable();
            $t->json('site_extra')->nullable();                 // سایر فیلدهای سایت که فرم ندارند (حفظ کامل داده)
        });

        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->nullable()->unique();
            $t->text('excerpt')->nullable();
            $t->longText('body')->nullable();
            $t->string('seo_title')->nullable();
            $t->text('seo_desc')->nullable();
            $t->string('published_text')->nullable();           // تاریخ شمسی به همان شکل سایت
            $t->boolean('active')->default(true);
            $t->json('extra')->nullable();
            $t->string('website_ref')->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('site_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('posts');
        Schema::table('products', function (Blueprint $t) {
            $t->dropColumn(['slug', 'lead_days', 'dimensions', 'material', 'color', 'age_group', 'seo_title', 'seo_desc', 'site_extra']);
        });
    }
};
