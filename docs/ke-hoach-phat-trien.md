# Kế hoạch phát triển Thợ Kề Nhà

Nguồn kế hoạch là `Ke-hoach-phat-trien-Tho-Ke-Nha.docx`, bản 1.0. Thợ Kề Nhà kết nối người có nhu cầu sửa chữa nhà với thợ sửa chữa, lắp đặt và đội cải tạo tại Thanh Hóa.

## Phạm vi bản đầu

- Dùng chung một app cho khách và thợ. Backend và trang quản trị nội bộ dùng Laravel. Website dành cho khách triển khai sau.
- Thử trong một cụm dân cư đã có thợ sẵn sàng phản hồi. Dùng tối thiểu 10 yêu cầu thật để kiểm tra luồng đặt việc và khả năng thu phí.
- Trang chủ có ba lựa chọn **Sửa đồ hỏng**, **Lắp đặt** và **Cải tạo**. Nút **Chưa biết cần thợ gì** cho phép gửi ảnh để được hỗ trợ phân loại.

| Nhánh | Ví dụ | Phạm vi ra mắt |
| --- | --- | --- |
| Sửa đồ hỏng | Rò rỉ nước, thay công tắc, sửa cửa kẹt, kiểm tra điều hòa | Mở điện nước trước. Mở cửa–khóa và điều hòa khi có thợ phù hợp. |
| Lắp đặt | Đèn, vòi nước, rèm, TV, camera | Mở theo chuyên môn của thợ đã được duyệt. |
| Sơn và cải tạo nhỏ | Sơn phòng, xử lý tường ẩm, cải tạo nhà vệ sinh hoặc phòng trọ | Thử với 1–2 đội tại khu vực có thể đi khảo sát. |

## Luồng nghiệp vụ

### Sửa chữa và lắp đặt

1. Khách chọn hạng mục, mô tả tình trạng, chọn khu vực và khung giờ mong muốn. Ảnh là tùy chọn.
2. Thợ gửi đề nghị kèm giờ hẹn và chi phí dự kiến. Khách chọn đề nghị rồi mỗi bên xác nhận lịch bằng tài khoản của mình. Khi đã đủ hai xác nhận, chỉ thợ được chọn xem địa chỉ và số điện thoại mà khách cung cấp cho việc đó.
3. Thợ báo đã làm xong. Khách xác nhận kết quả và có thể đánh giá. Phát sinh chi phí cần được khách xác nhận trong trao đổi trước khi thực hiện.

Trạng thái đi từ **Chờ đề nghị → Chờ xác nhận lịch → Đã đặt → Đang làm → Chờ khách xác nhận → Hoàn thành**. Khi hủy, ghi bên hủy, thời điểm và lý do.

Tin tìm thợ có hạn 5 ngày kể từ lúc khách gửi tin. Tin chưa chốt chuyển sang **Hết hạn**, ngừng hiển thị trong danh sách tìm thợ và không nhận thêm đề nghị. Khách tạo tin mới nếu vẫn cần thợ. Lịch đã được hai bên xác nhận và công việc đã chốt tiếp tục theo quy trình tương ứng.

### Cải tạo

1. Khách gửi ảnh hiện trạng và mô tả việc cần làm. Diện tích, ngân sách dự kiến và ngày bắt đầu là tùy chọn.
2. Thợ gửi đề nghị đồng ý khảo sát ở một khung giờ và khách chấp nhận đề nghị đó. Chỉ người thực hiện lịch đã xác nhận xem được thông tin liên hệ để đi khảo sát. Khách có thể so sánh báo giá ghi công, vật tư, tiến độ và bảo hành nếu có.
3. Khi khách chọn báo giá, app ghi nhận một đội phụ trách thi công và theo dõi đến hoàn thành.

Trạng thái đi từ **Chờ khảo sát → Đã hẹn khảo sát → Đã nhận báo giá → Đã chọn đội → Đang thi công → Hoàn thành**.

### Thợ và điều phối

- Thợ đăng ký chuyên môn, khu vực và tình trạng nhận việc. Hệ thống gửi việc phù hợp và hỗ trợ trao đổi qua tin nhắn.
- Quản trị viên duyệt hồ sơ thợ, gán người xử lý việc chưa có phản hồi và tiếp nhận báo hủy hoặc khiếu nại.

## Thiết kế kỹ thuật

- **Mobile** dùng React Native, Expo và TypeScript. Điều hướng theo vai trò, đăng việc, tải ảnh, nhận thông báo, trao đổi và theo dõi lịch.
- **API và quản trị** dùng Laravel và MySQL. Quản lý xác thực, quyền truy cập, hồ sơ thợ, đề nghị, lịch, tin nhắn, đánh giá, hỗ trợ và lịch sử xử lý ca.
- Lưu ảnh trong kho riêng và cấp quyền xem theo từng yêu cầu. Đưa thông báo vào hàng đợi, ghi nhận lỗi để thử lại. Việc mới vẫn hiển thị trong app.
- Dữ liệu gồm tài khoản và hồ sơ thợ, danh mục và khu vực, yêu cầu và ảnh, đề nghị và báo giá, lịch hẹn, tin nhắn, đánh giá, nhật ký trạng thái và lượt kết nối đủ điều kiện.
- Khi chốt lịch, dùng giao dịch MySQL để khóa yêu cầu và xử lý thao tác lặp. Mỗi yêu cầu chỉ có một lịch sửa đang hiệu lực hoặc một đội thi công đã chốt.
- Khách chỉ quản lý yêu cầu của mình. Chi tiết tin và hồ sơ thợ hiển thị `***` ở các trường địa chỉ cụ thể và số điện thoại chưa được chia sẻ. Địa chỉ xác minh của thợ dành riêng cho hồ sơ xác minh. Quyền xem thông tin liên hệ của khách được kiểm tra theo từng công việc và từng lịch đã xác nhận.
- Trước khi đưa cho khách, thử cả hai vai trò trên thiết bị thật. Kiểm tra tải ảnh khi mạng yếu, đổi vai trò, chốt trùng, hủy và đặt lại, quyền xem địa chỉ, nhận thông báo và xác nhận hoàn thành.

## Lộ trình sáu tuần

Lộ trình là ước tính cho một người phát triển, với điều kiện có khách và thợ sẵn sàng thử. Thời điểm phát hành công khai còn phụ thuộc xét duyệt.

| Tuần | Công việc | Kết quả cần kiểm tra |
| --- | --- | --- |
| 1 | Chọn cụm dân cư, phỏng vấn khách, tuyển 3–5 thợ điện nước, tìm 1–2 đội khảo sát, vẽ luồng và khởi tạo dự án. | Có người nhận việc thử, mẫu đăng yêu cầu và kịch bản thử hai vai trò. |
| 2 | Làm đăng nhập, chuyển vai trò, duyệt hồ sơ, danh mục, khu vực và đăng việc kèm ảnh. | Khách đăng việc trên điện thoại và quản trị viên thấy việc mới. |
| 3 | Làm danh sách việc, thông báo, đề nghị, lịch hẹn, tin nhắn và công cụ điều phối. | Một ca sửa hoặc lắp chạy từ đăng đến hoàn tất. |
| 4 | Thêm khảo sát, báo giá theo hạng mục, xác nhận hoàn thành và đánh giá. Kiểm thử quyền và lịch hẹn. | Một ca cải tạo chạy từ mô tả đến chọn đội và ghi nhận hoàn thành. |
| 5 | Phát hành bản thử nội bộ, điều phối ca thật và ghi thời gian phản hồi, lý do hủy. | Có dữ liệu thực tế và danh sách lỗi ảnh hưởng đến đặt việc. |
| 6 | Sửa các điểm khiến khách bỏ dở, hoàn tất thông tin phát hành và hỏi mức phí cụ thể với thợ đã có việc. | Quyết định thử tiếp trong cụm hiện tại hay mở sang khu vực kế bên. |

## Thử nghiệm ra mắt và doanh thu

- Mời chủ nhà trọ, cửa hàng nhỏ và cư dân trong cụm dùng app khi có việc thật. Hỏi thời gian họ cần để chọn thợ. Với ca cải tạo hoàn thành, xin phép trước khi dùng ảnh trước và sau để giới thiệu.
- Thử nghiệm ban đầu miễn phí để đo tỷ lệ đặt được lịch. Khách sửa hoặc lắp được đăng việc miễn phí. Khi có thợ nhận việc lặp lại, mức phí thử là **25.000 đồng/lượt** với thợ khi khách chọn đề nghị và hai bên xác nhận lịch. Thử hoàn phí khi khách hủy trước lịch hoặc không thể liên lạc.
- Với cải tạo, ghi nhận lịch khảo sát đã xác nhận để đo chất lượng yêu cầu. Sau vài ca khảo sát thật, thử mức phí riêng với đội và thống nhất điều kiện hoàn trước khi thu.
- Khách và thợ thanh toán trực tiếp tiền sửa hoặc thi công. Quản trị theo dõi phí kết nối, các khoản đã thu và lý do hoàn.

| Lượt trả phí/tháng | Lượt trả phí/ngày | Doanh thu/tháng |
| --- | --- | --- |
| 90 | 3 | 2.250.000 đồng |
| 180 | 6 | 4.500.000 đồng |
| 300 | 10 | 7.500.000 đồng |

Các mốc là doanh thu trước chi phí theo giả định 25.000 đồng/lượt và 30 ngày/tháng. Nếu 50% yêu cầu hợp lệ trở thành lượt trả phí, cần khoảng 20 yêu cầu/ngày để đạt 7,5 triệu đồng/tháng. Mức phí và tỷ lệ chuyển đổi đều là giả thuyết thử nghiệm.

## Điều kiện mở rộng

- Theo dõi tối thiểu 10 yêu cầu thật. Mỗi tuần ghi số yêu cầu hợp lệ, thời gian tới phản hồi đầu tiên, số lịch được xác nhận, số ca hoàn thành, số lượt thu và hoàn phí. Đối chiếu số phí thu với chi phí hỗ trợ, hạ tầng và tìm khách.
- Có ít nhất hai thợ từng nhận việc đồng ý trả mức phí thử cho lượt kết nối tiếp theo. Ghi riêng số thợ thực sự trả.
- Nếu nhiều ca chờ lâu, xem xét bổ sung thợ trực hoặc điều phối theo khung giờ. Nếu khách ít chọn dù đã có đề nghị, xem lại phí khảo sát, tốc độ đến và cách hiển thị hồ sơ.

## Nhận diện đề xuất

- Tên **Thợ Kề Nhà** gợi ý về người thợ ở gần. Slogan đề xuất là **Thợ gần nhà, việc khó có người lo.**
- Biểu tượng kết hợp mái nhà và cờ lê. [Mẫu biểu tượng trong tài liệu gốc](bieu-tuong-tham-khao.png).
- Dùng xanh lá `#147A48` cho nhận diện và nút chính, xanh đậm `#0C5133` cho tiêu đề, xanh nhạt `#E8F5ED` cho nền phụ.
- Trước khi công bố, tra cứu tên nhãn hiệu, tên trên kho ứng dụng và tên miền.
