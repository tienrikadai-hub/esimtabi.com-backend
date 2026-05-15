# Admin CTV eSIMs API

Tài liệu dành cho frontend tích hợp nhóm route quản trị eSIM cho CTV.

- Base URL: `{{base_url}}` (ví dụ: `http://localhost:8000`)
- Base Path: `/api/admin/ctv`
- Yêu cầu xác thực: `auth:sanctum`
- Yêu cầu quyền: `role:super-admin`
- Header bắt buộc: `Authorization: Bearer <ADMIN_TOKEN>`

## 1) GET /esims — Danh sách eSIM

- Mô tả: Lấy danh sách eSIM để quản trị hiển thị cho CTV.
- Method: `GET`
- URL đầy đủ: `{{base_url}}/api/admin/ctv/esims`
- Query params (tùy chọn):
  - `page` (number, mặc định 1): Trang hiện tại.
  - `per_page` (number, mặc định 20): Số phần tử mỗi trang.
  - `search` (string): Tìm kiếm theo tên sản phẩm/WM ID/Product ID.

- Ví dụ request (curl):

```bash
curl -X GET "{{base_url}}/api/admin/ctv/esims?page=1&per_page=20&search=Vietnam" \
  -H "Authorization: Bearer <ADMIN_TOKEN>"
```

- Ví dụ response (JSON):

```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 42,
        "product_name": "Vietnam 30 Days 10GB",
        "product_name_vi": "Việt Nam 30 ngày 10GB",
        "product_region": "Vietnam",
        "ctv_price": 100000,
        "is_show_on_ctv": true,
        "is_physical_sim": false,
        "days": 30
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total_items": 123,
      "total_pages": 7
    }
  }
}
```

- Ghi chú frontend:
  - Hiển thị danh sách dưới dạng bảng, gồm ít nhất các cột: `product_name`, `product_name_vi`, `product_region`, `ctv_price`, `is_show_on_ctv`.
  - Tạo công tắc (toggle switch) cho trường `is_show_on_ctv` mỗi dòng để bật/tắt.
  - Khi bật/tắt, gọi endpoint PATCH bên dưới và cập nhật trạng thái tại chỗ.

## 2) PATCH /{id}/toggle-is-show-on-ctv — Bật/Tắt hiển thị CTV

- Mô tả: Đảo trạng thái `is_show_on_ctv` cho một eSIM theo `id`.
- Method: `PATCH`
- URL đầy đủ: `{{base_url}}/api/admin/ctv/{id}/toggle-is-show-on-ctv`
- Path params:
  - `id` (number): ID của eSIM cần toggle.
- Body: Không yêu cầu.

- Ví dụ request (curl):

```bash
curl -X PATCH "{{base_url}}/api/admin/ctv/42/toggle-is-show-on-ctv" \
  -H "Authorization: Bearer <ADMIN_TOKEN>"
```

- Ví dụ response (JSON):

```json
{
  "success": true,
  "message": "Đã cập nhật trạng thái hiển thị cho CTV",
  "data": {
    "id": 42,
    "is_show_on_ctv": true
  }
}
```

- Ghi chú frontend:
  - Sau khi gọi PATCH thành công, cập nhật lại UI của dòng tương ứng (trạng thái toggle).
  - Không cần gọi lại toàn bộ danh sách nếu đã cập nhật trực tiếp giá trị `is_show_on_ctv` trong state.

## Trạng thái HTTP & Lỗi thường gặp

- `200 OK`: Thành công.
- `401 Unauthorized`: Thiếu hoặc sai token.
- `403 Forbidden`: Tài khoản không có quyền `super-admin`.
- `404 Not Found`: Không tìm thấy eSIM theo `id`.
- `422 Unprocessable Entity`: `id` không hợp lệ.
- `500 Internal Server Error`: Lỗi hệ thống.

## Gợi ý tích hợp frontend

- Luồng UI đề xuất:
  1. Gọi `GET /esims` để lấy danh sách.
  2. Render bảng với toggle theo trường `is_show_on_ctv`.
  3. Khi người dùng bật/tắt, gọi `PATCH /{id}/toggle-is-show-on-ctv`.
  4. Cập nhật trạng thái trong state (optimistic update) và hiển thị thông báo.

- Pseudocode (React):

```tsx
function toggleShowOnCtv(id: number, current: boolean) {
  setItems(prev => prev.map(it => it.id === id ? { ...it, is_show_on_ctv: !current } : it));
  fetch(`${BASE_URL}/api/admin/ctv/${id}/toggle-is-show-on-ctv`, {
    method: 'PATCH',
    headers: { Authorization: `Bearer ${adminToken}` }
  }).then(res => res.json()).then(json => {
    if (!json.success) {
      // rollback nếu lỗi
      setItems(prev => prev.map(it => it.id === id ? { ...it, is_show_on_ctv: current } : it));
      toast.error(json.message || 'Toggle thất bại');
    } else {
      toast.success('Đã cập nhật hiển thị CTV');
    }
  }).catch(() => {
    setItems(prev => prev.map(it => it.id === id ? { ...it, is_show_on_ctv: current } : it));
    toast.error('Lỗi kết nối');
  });
}
```

## Lưu ý

- Trường `is_show_on_ctv` đã được cast `boolean` trong model `Esim`, đảm bảo trả về đúng kiểu.
- Frontend có thể bổ sung filter theo `is_show_on_ctv` để nhanh chóng lọc các eSIM đang hiển thị/đang ẩn.


