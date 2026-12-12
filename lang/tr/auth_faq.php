<?php
declare(strict_types=1);

return [
    'faq.open' => 'Yardım ve sık sorulan soruları aç',
    'faq.tooltip' => 'Yardım ve SSS',
    'faq.title' => 'Yardım ve SSS',
    'faq.subtitle' => 'Giriş yapmadan hızlı yanıtlar',
    'faq.close' => 'Yardım penceresini kapat',
    'faq.welcome' => "Merhaba! Giriş ve kayıtla ilgili sık sorulan sorulara yanıt verebilirim.\nAşağıdan bir soru seçin veya bulmak için bir anahtar kelime yazın.",
    'faq.topics' => 'Sık sorulan sorular',
    'faq.search_label' => 'Sorularda ara',
    'faq.search_placeholder' => 'Bir kelime yazın, örn. şifre',
    'faq.no_results' => 'Aramanızla eşleşen bir soru yok. Başka bir kelime deneyin.',
    'faq.disclaimer' => 'Bu yanıtlar genel yardımdır, tıbbi tavsiye değildir. Acil durumda 112\'yi arayın.',

    'faq.banned.question' => 'Hesabım askıya alındı. Ne yapabilirim?',
    'faq.banned.answer' => "Hesabınız bir yönetici tarafından askıya alındı. Size nedenini açıklayan \"Your CHN account was suspended\" başlıklı bir e-posta gönderdik. Lütfen gelen kutunuzu ve spam / gereksiz klasörünü kontrol edin.\nBunun bir hata olduğunu düşünüyorsanız o e-postayı yanıtlayın. Askıyı yalnızca bir yönetici kaldırabilir.\nAcil Durum butonu hesap olmadan da çalışır.",
    'faq.banned.keywords' => 'askıya alındı, askı, ban, banlandı, engellendi, yasaklandı, kapatıldı, suspended',

    'faq.verify.question' => 'Doğrulama e-postası gelmedi.',
    'faq.verify.answer' => "\"Verify your CHN account\" başlıklı e-postayı gelen kutunuzda ve spam / gereksiz klasöründe arayın, e-posta adresinizi doğru yazdığınızdan emin olun.\nYeni bir bağlantı almak için e-posta adresiniz ve şifrenizle giriş yapmayı deneyin, ardından mesajın altındaki \"Doğrulama e-postasını yeniden gönder\" bağlantısına tıklayın.\nE-posta adresi yanlışsa doğru adresle yeniden kayıt olun.",
    'faq.verify.keywords' => 'doğrulama, doğrula, onay, aktivasyon, etkinleştirme, bağlantı, link, yeniden gönder, doğrulanmamış, mail, eposta',

    'faq.national_id.question' => 'T.C. Kimlik No veya pasaport numaram kabul edilmiyor.',
    'faq.national_id.answer' => "T.C. Kimlik No: tam 11 hane olmalı, ilk hanesi 0 olamaz ve gerçek, geçerli bir numara olmalıdır. Lütfen dikkatlice yeniden yazın.\nTürkiye vatandaşı değilseniz gerçek uyruğunuzu seçin ve pasaport ya da kimlik numaranızı girin: 5 ile 50 arası harf veya rakam (boşluk ve tire kullanılabilir).",
    'faq.national_id.keywords' => 'tc, kimlik, kimlik no, kimlik numarası, pasaport, uyruk, vatandaşlık, kabul edilmiyor, geçersiz, hatalı',

    'faq.register_error.question' => 'Kayıtta sadece "Bir sorun oluştu" yazıyor.',
    'faq.register_error.answer' => "Bu genellikle e-posta adresinin zaten kayıtlı olduğu anlamına gelir. Bir e-posta adresiyle yalnızca bir hesap açılabilir; bu adresle giriş yapmayı deneyin veya \"Şifrenizi mi unuttunuz?\" bağlantısını kullanın.\nİsimlerde yalnızca İngilizce ve Türkçe harfler (örneğin ç, ğ, ı, ö, ş, ü), boşluk, kesme işareti, nokta ve tire kullanılabilir. é gibi harfler veya Kiril harfleri kabul edilmez.\nFormdaki tüm alanlar zorunludur.",
    'faq.register_error.keywords' => 'kayıt, kayıt ol, üye ol, bir sorun oluştu, ters gitti, hata, karakter, harf, isim, ad, e-posta kayıtlı, zaten kayıtlı',

    'faq.password.question' => 'Şifremi unuttum. Nasıl sıfırlarım?',
    'faq.password.answer' => "Giriş sayfasında \"Şifrenizi mi unuttunuz?\" bağlantısına tıklayın ve doğrulanmış hesabınızın e-posta adresini girin. Size 30 dakika geçerli, tek kullanımlık bir sıfırlama bağlantısı göndereceğiz. Spam / gereksiz klasörünü de kontrol edin.\nYeni şifreniz en az 8 karakter olmalı ve en az bir harf ile bir rakam içermelidir.",
    'faq.password.keywords' => 'şifre, parola, unuttum, sıfırla, sıfırlama, değiştir, yeni şifre, kurallar, 8 karakter',

    'faq.roles.question' => 'Doktor, personel veya yönetici olarak nasıl kayıt olurum?',
    'faq.roles.answer' => "Kayıt sayfası yalnızca hasta hesabı oluşturur. Doktor, sağlık personeli ve yönetici hesaplarını bir CHN yöneticisi oluşturur; bu hesaplar e-posta doğrulaması olmadan hemen giriş yapabilir.\nBir devlet hastanesinde çalışıyorsanız yöneticinizden hesap isteyin.",
    'faq.roles.keywords' => 'doktor, hekim, personel, hemşire, yönetici, admin, rol, hastane çalışanı, hesap türü',

    'faq.locked.question' => '"Çok fazla başarısız giriş denemesi" yazıyor.',
    'faq.locked.answer' => "Art arda 5 kez yanlış şifre girilirse hesap 15 dakika kilitlenir. Kilitliyken doğru şifre bile çalışmaz.\n15 dakika bekleyin, sonra şifrenizi dikkatlice yazın: Caps Lock tuşunu kontrol edin ve yazdığınızı görmek için göz butonunu kullanın. Şifrenizi hatırlamıyorsanız \"Şifrenizi mi unuttunuz?\" bağlantısını kullanın.",
    'faq.locked.keywords' => 'kilit, kilitlendi, çok fazla, deneme, başarısız, yanlış şifre, hatalı şifre, bekle, 15 dakika',

    'faq.urgent.question' => 'Acil tıbbi yardıma ihtiyacım var ama hesabım yok.',
    'faq.urgent.answer' => "Bir can tehlikede olabilirse hemen 112'yi arayın.\nBu sayfadaki kırmızı Acil Durum butonuna da basabilirsiniz. Hesap olmadan çalışır ve konumunuzu hastane personeline gönderir. 112'yi aramanın yerine geçmez, ek bir uyarıdır.",
    'faq.urgent.keywords' => 'acil, acil durum, 112, ambulans, yardım, hesabım yok, konum',
];
