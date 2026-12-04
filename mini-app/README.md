# Diễn đàn Cộng đồng Diamond A6

## Chạy trên máy

Từ thư mục gốc dự án, chạy Docker Compose 2.24 trở lên rồi mở `http://127.0.0.1:20000/miniapp/`. Khi chưa có `env.docker`, stack dùng cấu hình local từ file mẫu và tạo `APP_KEY` trong volume ở lần khởi động đầu tiên.

```powershell
docker compose up -d --build --wait
```

Nếu chỉ phát triển giao diện, chạy từ thư mục `mini-app`.

```powershell
npm ci
npm run start
```

Trình duyệt dùng để xem giao diện. Để kiểm tra cấp quyền Zalo và mở diễn đàn, dùng bản Testing trên điện thoại.

## Triển khai web Mini App

Khi cần cấu hình riêng, sao chép `env.docker.example` thành `env.docker` cạnh `compose.yaml` trong thư mục của stack rồi điền thông tin triển khai. Khi chạy lại stack đã có dữ liệu, giữ `APP_KEY` của lần triển khai đó. R2 cần `APP_KEY` được khai báo riêng.

Với Dockhand Git stack, chọn `compose.yaml` ở thư mục gốc, bật **Build images on deploy** và để trống **Additional env file** khi chưa có file cấu hình riêng. Điền các giá trị triển khai trong **Environment variables**. Khi bật R2, đánh dấu `APP_KEY`, `R2_ACCESS_KEY_ID` và `R2_SECRET_ACCESS_KEY` là secret. Tên container Nginx dùng tên stack Dockhand làm tiền tố, theo dạng `<tên-stack>-nginx-1`.

Nginx phục vụ bản xem trước tại `/miniapp/` và API Laravel tại `/api/`. Compose map cổng `20000` của máy chủ vào cổng `80` của Nginx. Reverse proxy cùng Docker network dùng `<tên-stack>-nginx-1:80`. Proxy chạy trực tiếp trên máy chủ dùng `127.0.0.1:20000`. Proxy cần giữ header `Host` của domain công khai. Trên server, đặt `APP_ENV=production`, điền domain HTTPS vào `APP_URL`, bật `SESSION_SECURE_COOKIE` và cập nhật các callback của dịch vụ khách hàng.

`BRIDGE_DATA_STORE=local` lưu hồ sơ, liên kết tài khoản, OAuth và cấu hình quản trị vào SQLite trong volume của stack. Để dùng R2, điền `R2_ENDPOINT`, `R2_BUCKET`, `R2_ACCESS_KEY_ID`, `R2_SECRET_ACCESS_KEY` của bucket riêng tư có quyền đọc và ghi object. Giữ nguyên `R2_DATABASE_KEY` và `APP_KEY` giữa các lần triển khai, rồi đặt `BRIDGE_DATA_STORE=r2` và tạo lại stack. Khi key chưa tồn tại, lần khởi động đầu tiên khởi tạo cơ sở dữ liệu trên R2.

Ở chế độ R2, SQLite làm việc trên bộ nhớ tạm và ghi cơ sở dữ liệu vào R2 trước khi trả kết quả. Dùng một container `app` cho mỗi `R2_DATABASE_KEY`. Redis giữ phiên đăng nhập và cache tạm trong bộ nhớ. Các bản ghi local không tự chuyển sang bucket khi đổi chế độ.

## Kết nối Authentik

1. Trong admin Laravel, lưu URL nội bộ mà máy chủ Laravel truy cập được và API token của service account Authentik có quyền global **Can view User** và **Can add User**. Với Docker local, URL API có thể dùng http://host.docker.internal:19000. Bật AUTHENTIK_PROVISION_USERS. Tài khoản được tạo với tên zalo-<UUID> và thuộc tính zalo_bridge_sub.
2. Trong Authentik, cấu hình OAuth Source Zalo Bridge dùng các endpoint /oauth/authorize, /oauth/token và /oauth/userinfo của Laravel với PKCE S256. Đặt Source liên kết theo preferred_username khớp username zalo-<UUID> để sử dụng đúng tài khoản đã có qua API. Bật Source này trong flow đăng nhập Authentik.
3. Tạo OAuth2/OIDC Provider riêng cho Laravel, dùng callback HTTPS /auth/authentik/callback, scope zalo_bridge với claim zalo_bridge_sub từ thuộc tính của user Authentik và bật đưa claim vào ID token. Đặt AUTHENTIK_BASE_URL thành URL HTTPS công khai của Authentik, điền các biến AUTHENTIK_WEB_CLIENT_ID, AUTHENTIK_WEB_CLIENT_SECRET, AUTHENTIK_WEB_SLUG, AUTHENTIK_WEB_SIGNING_KEY rồi bật AUTHENTIK_WEB_ENABLED. Khóa xác minh là khóa công khai PEM của Provider được mã hóa Base64.

Laravel chỉ ký phiên DiscourseConnect sau khi Authentik xác nhận đúng danh tính Zalo. Cấu hình DiscourseConnect bên dưới dùng để giữ nguyên tài khoản diễn đàn và luồng không cần kích hoạt email.

## Kết nối Discourse

1. Trong `zalo-mini-discourse/env.docker`, đặt `DISCOURSE_CONNECT_CALLBACK` thành URL HTTPS chính xác của diễn đàn kèm `/session/sso_login`, ví dụ `https://forum.alnataplus.com/session/sso_login`. Đặt `DISCOURSE_CONNECT_SECRET` thành khóa ngẫu nhiên dùng chung với Discourse.
2. Trong Admin Discourse, đặt `discourse_connect_url` thành `https://<laravel>/auth/discourse`, nhập cùng giá trị `discourse_connect_secret` và bật `enable_discourse_connect`. API key đã dùng để kiểm tra REST trong admin Laravel là cấu hình riêng.
3. Chạy lại Laravel bằng `docker compose --env-file env.docker up -d --build --wait app` từ thư mục gốc. Khi đóng gói cho Zalo, đặt `VITE_API_BASE_URL` thành URL HTTPS của Laravel.

## Kết nối GLPI

Để bật đăng nhập GLPI trực tiếp, cấu hình `GLPI_ZALO_LOGIN_URL` và `GLPI_ZALO_HANDOFF_KEY` theo cổng GLPI của khách hàng. Người dùng mở **Mở cổng hỗ trợ** bằng danh tính Zalo đã xác minh.

Để triển khai luồng SAML của GLPI, làm theo các bước sau.

1. Trên GLPI của khách hàng, cài và bật plugin samlSSO. Đặt URL công khai của ứng dụng GLPI theo domain HTTPS đang dùng, rồi lấy Entity ID, ACS URL và SLO URL từ tab Service provider của cấu hình SAML.
2. Tạo ứng dụng và SAML Provider GLPI trong Authentik với đúng các URL từ GLPI. Nhập metadata và chứng chỉ ký của Provider vào GLPI. Dùng NameID ổn định theo username Authentik zalo-<UUID> cho cư dân, dùng định dạng NameID tương thích ở hai phía và giới hạn người được cấp quyền bằng policy của ứng dụng. Nếu dùng JIT, gán profile cư dân và entity phù hợp trong GLPI.
3. Điền GLPI_SSO_URL trong env.docker bằng liên kết khởi động SAML của nút đăng nhập Authentik trên GLPI. ACS URL chỉ dùng để nhận phản hồi SAML, còn API token GLPI dùng cho các kết nối REST đã có. Khởi động lại Laravel để tải cấu hình.

[Hướng dẫn GLPI và Authentik](https://integrations.goauthentik.io/documentation/glpi/)

## Luồng dành cho cư dân

- Cư dân chọn **Mở diễn đàn**, bấm **Tiếp tục với Zalo** và đồng ý chia sẻ thông tin. Laravel kiểm tra token, đồng bộ tài khoản với Authentik và chờ phiên Authentik được xác minh trước khi ký đăng nhập DiscourseConnect.
- Hồ sơ mới dùng địa chỉ nội bộ `<UUID>@zalo.invalid` chỉ để định danh tại Discourse. Laravel không xác nhận địa chỉ đó là email thật. Hồ sơ cũ giữ UUID và email đã xác minh.
- Cư dân đã từng dùng Zalo Web ở diễn đàn có thể chọn **Đã có tài khoản diễn đàn?** để liên kết trước lần đầu vào diễn đàn bằng Mini App. Hai ứng dụng Zalo có thể trả về các ID khác nhau cho cùng một người.
- **Mở cổng hỗ trợ** đăng nhập GLPI bằng Zalo khi cổng GLPI đã bật đăng nhập trực tiếp.

## Đóng gói bản Testing

```powershell
npm run build
zmp deploy --existing --testing
```

Dùng tài khoản Zalo có quyền trên Mini App Diamond A6 và quét QR của bản Testing trên điện thoại. Thư mục build là `www/`. Các biến `VITE_*` chỉ chứa địa chỉ công khai.

