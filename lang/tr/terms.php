<?php
declare(strict_types=1);

return [
    'terms.page_title' => 'Kullanım Koşulları',
    'terms.title' => 'CHN Kullanım Koşulları',
    'terms.version' => 'Sürüm {version} · {date}',
    'terms.close' => 'Kapat',
    'terms.back' => 'Kayıt sayfasına dön',
    'terms.intro' => 'Kıbrıs Sağlık Ağı\'na (CHN) kayıt olarak ve CHN\'yi kullanarak aşağıdaki koşulları okuduğunuzu, anladığınızı ve kabul ettiğinizi beyan edersiniz. Koşulları kabul etmiyorsanız lütfen hesap oluşturmayınız.',
    'terms.sections' => [
        [
            'title' => 'Hizmetin kapsamı',
            'items' => [
                'CHN; randevu, tıbbi vaka, tedavi takibi, geri bildirim ve acil durum bildirimi işlemlerini dijital ortamda kolaylaştıran bir platformdur.',
                'CHN tek başına bir sağlık kuruluşu değildir. Tanı, tedavi ve tıbbi kararlar yalnızca yetkili sağlık çalışanları tarafından verilir.',
                'CHN, yüz yüze muayenenin veya acil sağlık hizmetlerinin yerini tutmaz.',
            ],
        ],
        [
            'title' => 'Hesap ve kayıt',
            'items' => [
                'Kayıt sırasında verdiğiniz ad, doğum tarihi, uyruk, kimlik veya pasaport numarası, telefon, e-posta ve adres bilgilerinin doğru, güncel ve hesap sahibine ait olduğunu kabul edersiniz.',
                'Yanlış, eksik veya güncel olmayan bilgilerden doğan gecikme, hatalı işlem ve zararlardan siz sorumlusunuz.',
                'Başkasının kimliğiyle veya izinsiz olarak başkası adına hesap açmak yasaktır.',
                ['strong' => 'Adına hesap açılan kişi kaç yaşında olursa olsun, CHN hesabını kullanacak ve Molehi-AI dahil tüm özelliklerine erişecek kişinin 18 yaşını doldurmuş olduğunu kabul ve beyan edersiniz.', 'text' => '18 yaşından küçükler adına hesabı yalnızca velisi veya yasal temsilcisi açabilir ve kullanabilir.'],
                'Hesabınız kişiseldir; madde 2.4\'teki veli ve yasal temsilci kullanımı dışında başkasına devredilemez ve kullandırılamaz. Hesabın 18 yaşından küçük birine kullandırılmasından doğan sonuçlardan hesabı açan kişi sorumludur.',
            ],
        ],
        [
            'title' => 'Hesap güvenliği',
            'items' => [
                'Şifrenizi, doğrulama kodlarınızı ve e-posta hesabınızı korumak sizin sorumluluğunuzdadır. Bunları CHN çalışanları ve Molehi-AI dahil kimseyle paylaşmayınız.',
                'Şifrenizi veya kodunuzu paylaşmanız ya da cihazınızı korumasız bırakmanız nedeniyle hesabınızdan yapılan işlemlerden siz sorumlusunuz.',
                'Hesabınızın izinsiz kullanıldığından şüphelenirseniz şifrenizi hemen değiştirmeli ve durumu bildirmelisiniz.',
                'Ortak kullanılan cihazlarda işiniz bittiğinde çıkış yapmalı ve sohbet geçmişinizi temizlemelisiniz.',
                'Güvenlik amacıyla çok sayıda hatalı girişten sonra hesabınıza erişim geçici olarak durdurulabilir.',
                'E-posta ile iki faktörlü doğrulama (2FA) isteğe bağlıdır ve varsayılan olarak kapalıdır; Hesap Ayarları sayfasından açıp kapatabilirsiniz. 2FA\'yı etkinleştirmemek veya kapatmak sizin sorumluluğunuzdadır.',
            ],
        ],
        [
            'title' => 'Yapay zeka asistanı (Molehi-AI)',
            'items' => [
                'Molehi-AI bir insan, doktor veya sağlık çalışanı değil, otomatik yanıt üreten bir yapay zeka asistanıdır.',
                'Molehi-AI hata yapabilir. Yanıtları yanlış, eksik, güncel olmayan veya durumunuza uygun olmayan bilgiler içerebilir.',
                ['strong' => 'Molehi-AI\'nın yanıtlarını düşünmeden, sorgulamadan ve doğrulamadan uygulamayacağınızı kabul edersiniz.', 'text' => 'Sağlığınızı etkileyebilecek her bilgiyi, uygulamadan önce bir doktora veya yetkili sağlık çalışanına doğrulatmanız gerekir.'],
                'Yanıtlar yalnızca genel bilgilendirme amaçlıdır; tıbbi tavsiye, tanı, tedavi, reçete veya ikinci doktor görüşü değildir.',
                [
                    'text' => 'Molehi-AI\'nın yanıtına dayanarak:',
                    'list' => [
                        'ilaca başlamayacağınızı, ilacı bırakmayacağınızı veya dozunu değiştirmeyeceğinizi,',
                        'doktorunuzun verdiği tedaviyi değiştirmeyeceğinizi veya kesmeyeceğinizi,',
                        'doktora veya acil servise başvurmayı geciktirmeyeceğinizi,',
                        'kendinize veya başkasına tıbbi müdahalede bulunmayacağınızı',
                    ],
                    'after' => 'kabul edersiniz.',
                ],
                'Molehi-AI\'nın yanıtı ile doktorunuzun söyledikleri çelişirse doktorunuzun söyledikleri geçerlidir.',
                'Molehi-AI acil durumlarda kullanılmaz, acil çağrı yapmaz ve durumunuzu izlemez. Acil durumda sohbeti bırakıp derhal 112\'yi arayınız.',
                'Molehi-AI bir tıbbi cihaz veya klinik karar destek sistemi değildir. Sağlık çalışanları da yanıtlarını klinik karar vermek için kullanamaz.',
                'Molehi-AI tıbbi kayıtlarınıza, randevularınıza ve hesap bilgilerinize erişmez. Bu bilgiler için ilgili CHN sayfasını esas alınız.',
                'Yanıtlar hukuki, mali veya resmi görüş niteliği taşımaz ve CHN\'nin resmi beyanı sayılmaz.',
                'Aynı soruya farklı zamanlarda veya farklı dillerde farklı yanıtlar verilebilir.',
                'Mesajlarınız ve son sohbet geçmişiniz, yanıt üretilebilmesi için üçüncü taraf yapay zeka hizmet sağlayıcısına (Google) iletilir. Bu veriler yurt dışında ve sağlayıcının kendi koşullarına göre işlenebilir.',
                'Sohbete şifre, doğrulama kodu, kimlik veya pasaport numarası, iletişim bilgisi, kişisel sağlık bilgisi veya başka kişilere ait bilgi yazmayınız.',
                'Molehi-AI\'yı 18 yaşından küçük hiç kimse kullanamaz. Veli veya yasal temsilci, yönettiği hesapta çocuğun Molehi-AI\'yı kullanmasını önlemekle yükümlüdür.',
                'Molehi-AI\'nın kurallarını aşmaya çalışmak, ondan sistem veya başka kullanıcılar hakkında bilgi almaya çalışmak, zararlı içerik ürettirmek veya otomatik araçlarla istek göndermek yasaktır.',
                'Molehi-AI\'nın kesintisiz çalışacağı veya her soruya yanıt vereceği garanti edilmez. Hizmet değiştirilebilir, sınırlandırılabilir veya durdurulabilir.',
                'Bu bölümdeki kurallara aykırı kullanımdan ve yanıtları doğrulamadan verdiğiniz kararlardan doğan sonuçlar sizin sorumluluğunuzdadır.',
            ],
        ],
        [
            'title' => 'Acil durumlar',
            'items' => [
                'Hayati tehlike varsa önce 112\'yi arayınız. CHN üzerinden gönderilen acil durum talebi 112 aramasının yerini tutmaz.',
                'Acil durum talebinin iletilmesi; internet bağlantınıza, cihazınıza ve konum hizmetine bağlıdır. Talebin anında görüleceği veya belirli bir sürede müdahale edileceği garanti edilmez.',
                'GPS konumu hatalı olabilir. Gönderdiğiniz konumun ve adresin doğruluğunu kontrol etmek sizin sorumluluğunuzdadır.',
                'Acil durum talebi gönderdiğinizde konumunuz, adresiniz, paylaştığınız iletişim bilgileri ve IP adresiniz kaydedilir. Talebin yanıtlanması için gereken bilgiler yetkili sağlık personeline gösterilir.',
                'Asılsız acil durum bildirimi yasaktır; hesabınızın askıya alınmasına ve yasal işlem başlatılmasına neden olabilir.',
            ],
        ],
        [
            'title' => 'Tıbbi vakalar, randevular ve tedaviler',
            'items' => [
                'Şikayetlerinizi, belirtilerinizi ve sağlık geçmişinizi doğru ve eksiksiz bildirmek sizin sorumluluğunuzdadır.',
                'Vakalardaki aciliyet seviyesi bir tanı değildir. Yeni bir vakanın düşük seviyede görünmesi durumunuzun ciddi olmadığı anlamına gelmez.',
                'Vaka açmak veya randevu almak acil yardım talebi değildir. Vakalar sürekli olarak izlenmez.',
                'Durumunuz kötüleşirse randevu gününü beklemeden bir sağlık kuruluşuna başvurmalı, acil durumda 112\'yi aramalısınız.',
                'Randevular; doktorun, bölümün veya hastanenin durumuna göre değiştirilebilir veya iptal edilebilir.',
                'Randevunuzu takip etmek, zamanında gelmek ve gelemeyecekseniz iptal etmek sizin sorumluluğunuzdadır.',
                'Randevu saatine 2 saatten az kaldığında hasta tarafından çevrimiçi iptal yapılamaz; bu durumda ilgili hastaneyle doğrudan iletişime geçmeniz gerekir.',
                'CHN\'deki tedavi bilgileri doktorunuzun talimatlarını takip etmenize yardımcı olur. Anlamadığınız veya hatalı olduğunu düşündüğünüz bir bilgiyi uygulamadan önce doktorunuza sorunuz.',
                'CHN belirli bir tedavi sonucunu garanti etmez.',
            ],
        ],
        [
            'title' => 'Kişisel veriler ve gizlilik',
            'items' => [
                'CHN; kimlik, iletişim, adres, vaka, randevu, tanı, tedavi, geri bildirim ve acil durum bilgilerinizi hizmeti sunmak amacıyla işler.',
                'Sağlık bilgilerinize, görevleri gereği yetkili olan sağlık çalışanları erişebilir.',
                'Sistem yöneticileri (Admin) tıbbi vaka, tanı, tedavi ve acil durum sağlık detaylarına erişemez; yetkileri yalnızca hesap, kurum ve teknik güvenlik yönetimiyle sınırlıdır.',
                'Gerekli bilgiler, yetkilendirilmiş kamu kurumlarıyla yalnızca kendilerine verilen izinler kapsamında paylaşılabilir.',
                'Tıbbi kayıtlar, randevular ve acil durum bildirimleri, yasal saklama yükümlülükleri gereği hesap askıya alınsa veya kapatılsa dahi arşivde tutulabilir.',
                'CHN; oturumunuzu, dil tercihinizi ve son kullanılan hesabı hatırlamak için çerez kullanır. Ortak cihazlarda acil durum sayfasındaki kayıtlı hesap bilgisini temizleyebilirsiniz.',
                'CHN verilerinizi korumak için teknik önlemler alır. Ancak internet üzerinden yapılan hiçbir işlem tamamen risksiz değildir.',
                'Kişisel verilerinize ilişkin yasal haklarınız saklıdır. Taleplerinizi Geri Bildirim ve Destek sayfasından iletebilirsiniz.',
            ],
        ],
        [
            'title' => 'Yasak kullanımlar',
            'items' => [
                'Başka kullanıcıların bilgilerine izinsiz erişmek veya erişmeye çalışmak yasaktır.',
                'Güvenlik önlemlerini aşmak, sistemi izinsiz test etmek, zararlı yazılım yüklemek veya hizmeti aşırı yüklemek yasaktır.',
                'Verileri otomatik araçlarla toplamak, kopyalamak veya izinsiz paylaşmak yasaktır.',
                'Hakaret, tehdit, ayrımcılık içeren, yanıltıcı veya hukuka aykırı içerik göndermek yasaktır.',
                'Sahte vaka açmak veya kullanmayacağınız randevuları almak yasaktır.',
            ],
        ],
        [
            'title' => 'Bildirimler ve e-postalar',
            'items' => [
                'CHN size hesap, güvenlik ve randevu işlemleriyle ilgili bildirim ve e-posta gönderebilir.',
                'E-postalar gecikebilir, ulaşmayabilir veya istenmeyen klasörüne düşebilir. Önemli bilgileri CHN hesabınızdan kontrol etmek sizin sorumluluğunuzdadır.',
            ],
        ],
        [
            'title' => 'Hizmetin sürekliliği ve üçüncü taraflar',
            'items' => [
                'CHN\'nin kesintisiz veya hatasız çalışacağı garanti edilmez. Bakım, güncelleme, teknik arıza veya internet kesintisi nedeniyle hizmet durabilir.',
                'CHN\'ye erişememeniz sağlık hizmeti almanızı geciktirmemelidir. Bu durumda doğrudan hastaneye başvurunuz, acil durumda 112\'yi arayınız.',
                'E-posta, konum, internet ve yapay zeka gibi üçüncü taraf hizmetlerindeki kesinti ve hatalar CHN\'nin denetimi dışındadır.',
                'Doğal afet, salgın, savaş, elektrik veya iletişim kesintisi gibi mücbir sebeplerden doğan aksaklıklardan CHN sorumlu tutulamaz.',
                'Arayüz çevirileri kolaylık amacıyla sunulur. Emin olmadığınız tıbbi ifadeleri sağlık çalışanına sorunuz.',
            ],
        ],
        [
            'title' => 'Hesabın askıya alınması',
            'items' => [
                'Bu koşullara aykırı kullanımda hesabınız uyarı yapılmadan sınırlandırılabilir veya askıya alınabilir.',
                'Askıya alma kararının hatalı olduğunu düşünüyorsanız CHN ile iletişime geçebilirsiniz.',
                'Hesabınızın askıya alınması hastanelerden sağlık hizmeti alma hakkınızı etkilemez.',
            ],
        ],
        [
            'title' => 'Fikri mülkiyet',
            'items' => [
                'CHN\'nin yazılımı, tasarımı, metinleri ve logosu izinsiz kopyalanamaz, değiştirilemez veya ticari amaçla kullanılamaz.',
            ],
        ],
        [
            'title' => 'Sorumluluğun sınırlandırılması',
            'items' => [
                [
                    'text' => 'CHN, yürürlükteki hukukun izin verdiği en geniş ölçüde aşağıdakilerden doğan zararlardan sorumlu değildir:',
                    'list' => [
                        'Molehi-AI yanıtlarının doğrulanmadan uygulanması,',
                        'yanlış, eksik veya güncel olmayan bilgi verilmesi,',
                        'acil durumda 112\'nin aranmaması veya geç aranması,',
                        'hesabın, şifrenin veya cihazın korunmaması,',
                        'hizmet kesintileri ve üçüncü taraf hizmetlerindeki hatalar,',
                        'bu koşullara aykırı kullanım.',
                    ],
                ],
                'Bu koşullardaki hiçbir madde, hukuken sınırlandırılamayan veya kaldırılamayan sorumlulukları ve haklarınızı ortadan kaldırmaz.',
                'Koşullara aykırı kullanımınız nedeniyle üçüncü kişilerin uğradığı zararlardan, yürürlükteki hukuk çerçevesinde siz sorumlusunuz.',
            ],
        ],
        [
            'title' => 'Son hükümler',
            'items' => [
                'Bu koşullar güncellenebilir. Önemli değişikliklerde yeni sürümü yeniden onaylamanız istenebilir.',
                'Bir maddenin geçersiz sayılması diğer maddelerin geçerliliğini etkilemez.',
                'Bu koşullara Kuzey Kıbrıs\'ta yürürlükte olan mevzuat uygulanır ve uyuşmazlıklarda yetkili mahkemeler görevlidir.',
                'Koşullar birden fazla dilde sunulabilir. Diller arasında farklılık olması halinde Türkçe metin esas alınır.',
            ],
        ],
    ],
];
