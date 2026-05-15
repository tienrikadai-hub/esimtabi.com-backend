<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('esims', function (Blueprint $table) {
            $table->id();

            $table->string('wmproduct_id')->unique();     
            $table->string('product_id')->unique();       
            $table->string('product_name');               
            $table->string('product_name_lang')->nullable(); 
            $table->string('product_region');            
            $table->integer('product_type');              
            $table->integer('product_price');     
            $table->integer('product_c_price');    
            $table->integer('csight');
            $table->boolean('le_sim')->default(false);
            $table->boolean('is_buy')->default(false);
            $table->string('supplier');
            $table->string('product_name_vi')->nullable();
            $table->integer('count_buy')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esims');
    }
};

