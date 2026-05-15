# Tính năng Quản lý Gói Bestseller

## Tổng quan
Tính năng cho phép admin đánh dấu và sắp xếp thứ tự các gói eSIM bestseller, hiển thị trên trang chủ để tăng conversion rate.

## Các thành phần đã tạo

### 1. Database Migration
- File: `database/migrations/2026_02_15_044449_add_is_bestseller_to_esims_table.php`
- Thêm 2 cột mới vào bảng `esims`:
  - `is_bestseller` (boolean): Đánh dấu gói có phải bestseller không
  - `bestseller_order` (integer): Thứ tự hiển thị (số nhỏ hơn = ưu tiên cao hơn)

### 2. Backend API Endpoints
File: `app/Http/Controllers/EsimController.php`

#### GET /api/bestseller-esims
- Lấy danh sách các gói bestseller
- Query params:
  - `limit` (optional): Số lượng gói cần lấy (mặc định: 6, 0 = tất cả)
- Response: Array các gói eSIM bestseller, sắp xếp theo `bestseller_order` ASC

#### POST /api/esims/{id}/toggle-bestseller
- Bật/tắt trạng thái bestseller cho một gói
- Tự động set `bestseller_order` = max + 1 khi bật
- Response: Thông tin gói đã cập nhật

#### PUT /api/esims/{id}/bestseller-order
- Cập nhật thứ tự hiển thị của gói bestseller
- Body: `{ "order": number }`
- Response: Thông tin gói đã cập nhật

### 3. Admin Pages

#### Trang Quản lý eSIM (`/admin/esims`)
- Thêm nút "Star" để toggle bestseller status
- Hiển thị badge "Best" cho các gói đã được đánh dấu
- Hỗ trợ cả desktop và mobile view

#### Trang Quản lý Bestseller (`/admin/bestseller-esims`)
- Hiển thị danh sách tất cả gói bestseller
- Drag & drop để sắp xếp thứ tự (sử dụng @dnd-kit)
- Xóa gói khỏi danh sách bestseller
- Tự động lưu thứ tự khi kéo thả

### 4. Frontend Component

#### SectionPopularPackages
- File: `esimdulich/src/components/SectionPopularPackages.tsx`
- Hiển thị 8 gói bestseller trên trang chủ (có thể tùy chỉnh limit)
- Design hiện đại với ranking badges và animations
- Nút "Mua ngay" redirect đến trang thanh toán
- Responsive design cho mobile/tablet/desktop
- Sử dụng API `/api/bestseller-esims` thay vì API đơn hàng cũ

## Cách sử dụng

### Bước 1: Chạy Migration
```bash
php artisan migrate
```

### Bước 2: Đánh dấu gói Bestseller
1. Vào trang `/admin/esims`
2. Nhấn nút "Star" ở cột "Thao tác" để đánh dấu gói làm bestseller
3. Gói sẽ được thêm vào danh sách bestseller với thứ tự tự động

### Bước 3: Sắp xếp thứ tự
1. Vào trang `/admin/bestseller-esims`
2. Kéo thả các gói để sắp xếp thứ tự hiển thị
3. Thứ tự sẽ được lưu tự động

### Bước 4: Xem kết quả
- Truy cập trang chủ để xem section "Gói eSIM Bán Chạy"
- Section sẽ tự động ẩn nếu không có gói bestseller nào

## Thư viện đã cài đặt
```bash
npm install @dnd-kit/core @dnd-kit/sortable @dnd-kit/utilities
```

## Menu Admin
Đã thêm link "Gói Bestseller" vào menu admin (giữa "Quản lý eSIM" và "Gói sim CTV")

## Tính năng nổi bật
- ✅ Drag & drop sắp xếp thứ tự trực quan
- ✅ Toggle bestseller nhanh chóng từ trang quản lý eSIM
- ✅ Tự động lưu thứ tự khi kéo thả
- ✅ Responsive design cho mobile
- ✅ Animations mượt mà với Framer Motion
- ✅ Badge hiển thị thứ hạng (#1, #2, #3...)
- ✅ Tích hợp sẵn với flow thanh toán

## Lưu ý
- API `/api/bestseller-esims` trả về array trực tiếp, không có wrapper object
- Gói bestseller chỉ cần có `is_bestseller = true` và `product_price > 0`
- Thứ tự hiển thị: `bestseller_order` ASC, sau đó `count_buy` DESC
- Component tự động ẩn nếu không có gói bestseller nào

## Troubleshooting
Nếu không thấy gói bestseller hiển thị:
1. Kiểm tra console log trong browser DevTools
2. Kiểm tra API response: `curl http://localhost:8000/api/bestseller-esims?limit=100`
3. Đảm bảo đã chạy migration: `php artisan migrate`
4. Kiểm tra database: `SELECT * FROM esims WHERE is_bestseller = 1`
