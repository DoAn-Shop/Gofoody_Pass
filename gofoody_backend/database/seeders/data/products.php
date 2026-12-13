<?php

// Dữ liệu demo cho ProductSeeder. Mỗi dòng:
// [sku, slug danh mục, đơn vị, name_vi, name_en, giá (VNĐ), tags, KM]
// KM = null hoặc [sale_price, ngày bắt đầu, ngày kết thúc] tính tương đối theo lúc seed (âm = quá khứ).
// Tags có tên món (canh-chua, trung-chien...) để chatbot gợi ý nguyên liệu cho 10 món demo.
return [
    // Rau củ
    ['RC01', 'rau-cu', 'bó', 'Rau muống', 'Water spinach', 12000, 'rau,chay,re,sinh-vien,rau-muong-xao-toi', [10000, -2, 5]],
    ['RC02', 'rau-cu', 'túi', 'Cà chua 500g', 'Tomatoes 500g', 15000, 'rau,chay,re,canh-chua,trung-chien-ca-chua,dau-hu-sot-ca', null],
    ['RC03', 'rau-cu', 'bó', 'Hành lá', 'Spring onions', 5000, 'gia-vi,chay,re,trung-chien-ca-chua,com-ga,canh-bi-do', null],
    ['RC04', 'rau-cu', 'túi', 'Tỏi 200g', 'Garlic 200g', 15000, 'gia-vi,chay,re,rau-muong-xao-toi,mi-xao-bo', null],
    ['RC05', 'rau-cu', 'túi', 'Hành tây 500g', 'Onions 500g', 16000, 'rau,chay,re,mi-xao-bo', null],
    ['RC06', 'rau-cu', 'kg', 'Bí đỏ', 'Pumpkin', 22000, 'rau,chay,canh-bi-do', null],
    ['RC07', 'rau-cu', 'bó', 'Cải ngọt', 'Choy sum', 10000, 'rau,chay,re,mi-xao-bo', null],
    ['RC08', 'rau-cu', 'túi', 'Đậu bắp 300g', 'Okra 300g', 12000, 'rau,chay,re,canh-chua', null],
    ['RC09', 'rau-cu', 'túi', 'Giá đỗ 300g', 'Bean sprouts 300g', 8000, 'rau,chay,re,canh-chua', null],
    ['RC10', 'rau-cu', 'kg', 'Dưa leo', 'Cucumber', 20000, 'rau,chay,re,banh-mi-op-la', null],
    ['RC11', 'rau-cu', 'túi', 'Gừng 100g', 'Ginger 100g', 8000, 'gia-vi,chay,re,com-ga', null],
    ['RC12', 'rau-cu', 'túi', 'Ớt hiểm 100g', 'Bird\'s eye chili 100g', 7000, 'gia-vi,chay,re,ca-kho-to', null],
    ['RC13', 'rau-cu', 'kg', 'Khoai tây', 'Potatoes', 28000, 'rau,chay', null],
    ['RC14', 'rau-cu', 'bó', 'Rau ngò om và ngò gai', 'Rice paddy herb and sawtooth coriander', 5000, 'rau,chay,re,canh-chua', null],
    ['RC15', 'rau-cu', 'gói', 'Đậu hũ trắng (2 miếng)', 'White tofu (2 pieces)', 8000, 'chay,re,sinh-vien,dau-hu-sot-ca', null],

    // Trái cây
    ['TC01', 'trai-cay', 'quả', 'Dứa (thơm)', 'Pineapple', 18000, 'trai-cay,chay,re,canh-chua', null],
    ['TC02', 'trai-cay', 'kg', 'Chuối già', 'Bananas', 25000, 'trai-cay,chay,an-sang', null],
    ['TC03', 'trai-cay', 'kg', 'Cam sành', 'King oranges', 35000, 'trai-cay,chay', null],
    ['TC04', 'trai-cay', 'kg', 'Táo đỏ', 'Red apples', 60000, 'trai-cay,chay', [52000, -10, -3]],
    ['TC05', 'trai-cay', 'kg', 'Dưa hấu', 'Watermelon', 15000, 'trai-cay,chay,re', null],
    ['TC06', 'trai-cay', 'kg', 'Xoài cát', 'Cat mango', 55000, 'trai-cay,chay', null],

    // Thịt cá
    ['TH01', 'thit-ca', 'hộp', 'Thịt ba rọi 500g', 'Pork belly 500g', 75000, 'thit,thit-kho-trung', null],
    ['TH02', 'thit-ca', 'hộp', 'Thịt heo xay 300g', 'Minced pork 300g', 45000, 'thit,canh-bi-do', null],
    ['TH03', 'thit-ca', 'hộp', 'Thịt bò thăn 300g', 'Beef tenderloin 300g', 95000, 'thit,mi-xao-bo', null],
    ['TH04', 'thit-ca', 'kg', 'Đùi gà góc tư', 'Chicken leg quarters', 65000, 'thit,com-ga', null],
    ['TH05', 'thit-ca', 'hộp', 'Cá basa phi lê 500g', 'Basa fish fillet 500g', 45000, 'ca,canh-chua,ca-kho-to', [39000, -1, 6]],
    ['TH06', 'thit-ca', 'kg', 'Cá lóc làm sạch', 'Cleaned snakehead fish', 85000, 'ca,canh-chua,ca-kho-to', null],
    ['TH07', 'thit-ca', 'hộp', 'Tôm thẻ 300g', 'Whiteleg shrimp 300g', 70000, 'hai-san', null],
    ['TH08', 'thit-ca', 'gói', 'Chả lụa 250g', 'Vietnamese pork roll 250g', 40000, 'thit,an-sang,banh-mi-op-la', null],

    // Trứng & sữa
    ['TS01', 'trung-sua', 'vỉ', 'Trứng gà (vỉ 10 quả)', 'Chicken eggs (10 pack)', 32000, 'trung,an-sang,sinh-vien,trung-chien-ca-chua,banh-mi-op-la', [29000, -3, 4]],
    ['TS02', 'trung-sua', 'vỉ', 'Trứng vịt (vỉ 10 quả)', 'Duck eggs (10 pack)', 38000, 'trung,thit-kho-trung', null],
    ['TS03', 'trung-sua', 'vỉ', 'Trứng gà (vỉ 4 quả)', 'Chicken eggs (4 pack)', 13000, 'trung,an-sang,sinh-vien,re,trung-chien-ca-chua,banh-mi-op-la', null],
    ['TS04', 'trung-sua', 'hộp', 'Sữa tươi có đường 180ml', 'Sweetened fresh milk 180ml', 8000, 'sua,an-sang,sinh-vien,re', [7000, -5, 10]],
    ['TS05', 'trung-sua', 'hộp', 'Sữa tươi không đường 1L', 'Unsweetened fresh milk 1L', 34000, 'sua,an-sang', null],
    ['TS06', 'trung-sua', 'hộp', 'Sữa đậu nành 200ml', 'Soy milk 200ml', 6000, 'sua,an-sang,sinh-vien,re,chay', null],
    ['TS07', 'trung-sua', 'hộp', 'Sữa chua ăn có đường', 'Sweetened yogurt', 7000, 'sua,an-sang,sinh-vien,re', null],
    ['TS08', 'trung-sua', 'lon', 'Sữa đặc có đường 380g', 'Sweetened condensed milk 380g', 25000, 'sua,an-sang', null],

    // Đồ khô & gia vị
    ['DK01', 'do-kho', 'túi', 'Gạo ST25 túi 5kg', 'ST25 rice 5kg', 180000, 'gao,com-ga', null],
    ['DK02', 'do-kho', 'túi', 'Gạo trắng túi 2kg', 'White rice 2kg', 38000, 'gao,sinh-vien,com-ga', null],
    ['DK03', 'do-kho', 'chai', 'Nước mắm 500ml', 'Fish sauce 500ml', 22000, 'gia-vi,trung-chien-ca-chua,thit-kho-trung,ca-kho-to,com-ga', null],
    ['DK04', 'do-kho', 'chai', 'Dầu ăn 1 lít', 'Cooking oil 1L', 48000, 'gia-vi,chay', [42000, -4, 3]],
    ['DK05', 'do-kho', 'chai', 'Dầu ăn 400ml', 'Cooking oil 400ml', 19000, 'gia-vi,chay,re,sinh-vien,trung-chien-ca-chua,rau-muong-xao-toi', null],
    ['DK06', 'do-kho', 'túi', 'Đường cát trắng 1kg', 'White sugar 1kg', 25000, 'gia-vi,chay,thit-kho-trung,ca-kho-to', null],
    ['DK07', 'do-kho', 'gói', 'Muối i-ốt 500g', 'Iodized salt 500g', 6000, 'gia-vi,chay,re', null],
    ['DK08', 'do-kho', 'gói', 'Hạt nêm 400g', 'Seasoning powder 400g', 32000, 'gia-vi', null],
    ['DK09', 'do-kho', 'gói', 'Tiêu xay 50g', 'Ground pepper 50g', 15000, 'gia-vi,chay,re,ca-kho-to', null],
    ['DK10', 'do-kho', 'chai', 'Dầu hào 350g', 'Oyster sauce 350g', 28000, 'gia-vi,mi-xao-bo', null],
    ['DK11', 'do-kho', 'chai', 'Nước tương 500ml', 'Soy sauce 500ml', 18000, 'gia-vi,chay,re,dau-hu-sot-ca', null],
    ['DK12', 'do-kho', 'chai', 'Tương ớt 250g', 'Chili sauce 250g', 12000, 'gia-vi,chay,re,banh-mi-op-la', null],
    ['DK13', 'do-kho', 'gói', 'Me chua 100g', 'Tamarind 100g', 10000, 'gia-vi,chay,re,canh-chua', null],
    ['DK14', 'do-kho', 'hộp', 'Pate gan 170g', 'Liver pate 170g', 18000, 'an-sang,re,banh-mi-op-la', null],
    ['DK15', 'do-kho', 'hộp', 'Ngũ cốc yến mạch 400g', 'Oat cereal 400g', 55000, 'an-sang,chay', null],
    ['DK16', 'do-kho', 'gói', 'Bột ngũ cốc dinh dưỡng 25g', 'Instant cereal drink 25g', 4000, 'an-sang,sinh-vien,re,chay', null],

    // Mì & đồ ăn liền
    ['MI01', 'mi-an-lien', 'gói', 'Mì gói tôm chua cay', 'Hot and sour shrimp instant noodles', 4500, 'mi,sinh-vien,re', [4000, -7, 7]],
    ['MI02', 'mi-an-lien', 'gói', 'Mì trứng khô 500g', 'Dried egg noodles 500g', 22000, 'mi,mi-xao-bo', null],
    ['MI03', 'mi-an-lien', 'gói', 'Phở bò ăn liền', 'Instant beef pho', 8000, 'mi,an-sang,sinh-vien,re', null],
    ['MI04', 'mi-an-lien', 'gói', 'Cháo thịt bằm ăn liền', 'Instant minced pork congee', 6000, 'an-sang,sinh-vien,re', null],
    ['MI05', 'mi-an-lien', 'gói', 'Miến dong 200g', 'Glass noodles 200g', 18000, 'mi,re,chay', null],
    ['MI06', 'mi-an-lien', 'hộp', 'Mì ly hải sản', 'Seafood cup noodles', 12000, 'mi,sinh-vien,re', null],

    // Đồ uống
    ['DU01', 'do-uong', 'chai', 'Nước suối 500ml', 'Mineral water 500ml', 5000, 'do-uong,sinh-vien,re', null],
    ['DU02', 'do-uong', 'chai', 'Nước suối 1,5 lít', 'Mineral water 1.5L', 10000, 'do-uong,re', null],
    ['DU03', 'do-uong', 'chai', 'Trà xanh đóng chai 455ml', 'Bottled green tea 455ml', 10000, 'do-uong,sinh-vien,re', null],
    ['DU04', 'do-uong', 'lon', 'Nước ngọt có ga 330ml', 'Soft drink 330ml', 10000, 'do-uong,sinh-vien,re', [8500, -14, -7]],
    ['DU05', 'do-uong', 'lon', 'Cà phê sữa đóng lon', 'Canned milk coffee', 12000, 'do-uong,an-sang,sinh-vien,re', null],
    ['DU06', 'do-uong', 'chai', 'Nước dừa xiêm 350ml', 'Coconut water 350ml', 15000, 'do-uong,re,thit-kho-trung', null],
    ['DU07', 'do-uong', 'hộp', 'Nước cam ép 1 lít', 'Orange juice 1L', 42000, 'do-uong,an-sang', [36000, 3, 10]],
    ['DU08', 'do-uong', 'hộp', 'Cà phê hòa tan 3 trong 1 (20 gói)', 'Instant coffee 3-in-1 (20 sachets)', 55000, 'do-uong,an-sang', null],

    // Bánh & ăn vặt
    ['BA01', 'banh-an-vat', 'túi', 'Bánh mì tươi (2 ổ)', 'Fresh baguettes (2 pieces)', 8000, 'an-sang,sinh-vien,re,banh-mi-op-la', null],
    ['BA02', 'banh-an-vat', 'gói', 'Bánh mì sandwich', 'Sandwich bread', 22000, 'an-sang', null],
    ['BA03', 'banh-an-vat', 'hộp', 'Xôi đậu xanh', 'Sticky rice with mung beans', 12000, 'an-sang,sinh-vien,re,chay', null],
    ['BA04', 'banh-an-vat', 'gói', 'Bánh bông lan nhỏ', 'Small sponge cake', 6000, 'an-vat,an-sang,sinh-vien,re', null],
    ['BA05', 'banh-an-vat', 'gói', 'Snack khoai tây', 'Potato chips', 10000, 'an-vat,sinh-vien,re', [8000, -2, 12]],
    ['BA06', 'banh-an-vat', 'hộp', 'Bánh quy bơ', 'Butter cookies', 45000, 'an-vat', [39000, -20, -5]],
    ['BA07', 'banh-an-vat', 'gói', 'Đậu phộng rang 200g', 'Roasted peanuts 200g', 18000, 'an-vat,chay,re', null],
    ['BA08', 'banh-an-vat', 'gói', 'Kẹo dẻo trái cây', 'Fruit gummies', 8000, 'an-vat,re', null],
    ['BA09', 'banh-an-vat', 'gói', 'Bánh tráng trộn', 'Mixed rice paper salad', 15000, 'an-vat,sinh-vien,re', null],
];
