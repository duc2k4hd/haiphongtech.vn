<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('brands', 'position')) {
            Schema::table('brands', function (Blueprint $table) {
                $table->unsignedInteger('position')
                    ->nullable()
                    ->after('status')
                    ->index()
                    ->comment('Thứ tự ưu tiên hiển thị (nhỏ xếp trước, null xếp A-Z phía sau)');
            });
        }

        // Khởi tạo thứ tự ưu tiên mặc định theo danh sách chỉ định
        $orderedNames = [
            'Autonics', 'Omron', 'Panasonic', 'Keyence', 'Molex', 'JST', 'Cognex', 'Proface',
            'Samwon', 'Kg-Auto', 'Mitsubishi', 'Rootech', 'Woonyoung', 'Honeywell', 'Jeono',
            'Kacon', 'Koino', 'Qlight', 'ABB', 'Airtac', 'Allen Bradley', 'Boxco', 'Brady',
            'Chint', 'Delta', 'Dewalt', 'Fotek', 'Fuji', 'Hanyoung', 'Hioki', 'IDEC', 'IFM',
            'INVT', 'Leadshine', 'Lightstar', 'LS', 'Meanwell', 'Optex', 'Pepperl+Fuchs',
            'Safect', 'Sangjin', 'Schneider', 'Segibiz', 'SICK', 'Siemens', 'Sunjin',
            'Weintek', 'Xinje', 'Youngshin',
        ];

        $priorityMap = [];
        foreach ($orderedNames as $idx => $name) {
            $pos = $idx + 1;
            $slugKey = Str::slug($name);
            $compactKey = str_replace('-', '', $slugKey);
            $priorityMap[$slugKey] = $pos;
            $priorityMap[$compactKey] = $pos;
            $priorityMap[mb_strtolower(trim($name), 'UTF-8')] = $pos;
        }

        $brands = DB::table('brands')->select(['id', 'name', 'slug'])->get();
        foreach ($brands as $brand) {
            $nameLower = mb_strtolower(trim((string) $brand->name), 'UTF-8');
            $slugLower = trim((string) $brand->slug);
            $compactSlug = str_replace('-', '', $slugLower);
            $compactNameSlug = str_replace('-', '', Str::slug((string) $brand->name));

            $pos = $priorityMap[$slugLower]
                ?? $priorityMap[$nameLower]
                ?? $priorityMap[$compactSlug]
                ?? $priorityMap[$compactNameSlug]
                ?? null;

            if ($pos !== null) {
                DB::table('brands')->where('id', $brand->id)->update(['position' => $pos]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('brands', 'position')) {
            Schema::table('brands', function (Blueprint $table) {
                $table->dropIndex(['position']);
                $table->dropColumn('position');
            });
        }
    }
};
