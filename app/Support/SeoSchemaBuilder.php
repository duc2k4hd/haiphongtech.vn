<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use Illuminate\Support\Str;

class SeoSchemaBuilder
{
    public static function detectImageMime(string $url): string
    {
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?? ''));
        return match (pathinfo($path, PATHINFO_EXTENSION)) {
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'svg'  => 'image/svg+xml',
            default => 'image/jpeg',
        };
    }

    public static function siteBaseUrl(): string
    {
        return rtrim(WpUrl::absolute('/'), '/');
    }

    public static function resolveBrandInfo(?object $settings): array
    {
        $baseUrl = self::siteBaseUrl();
        $siteName = trim((string) ($settings->name ?? 'Hải Phòng Tech')) ?: 'Hải Phòng Tech';
        $companyName = trim((string) ($settings->company ?? 'CÔNG TY TNHH HẢI PHÒNG TECH')) ?: $siteName;
        $logoUrl = !empty($settings->site_logo)
            ? WpUrl::absolute((string) $settings->site_logo)
            : WpUrl::absolute('/wp-content/uploads/2025/03/logo-hai-phong-tech.webp');
        $ogImage = !empty($settings->og_image)
            ? WpUrl::absolute((string) $settings->og_image)
            : $logoUrl;
        $email = trim((string) ($settings->email ?? 'kinhdoanhhpt@haiphongtech.vn')) ?: 'kinhdoanhhpt@haiphongtech.vn';
        $hotline = trim((string) ($settings->hotline ?? ($settings->phone ?? '0866 555 212'))) ?: '0866 555 212';
        $address = trim((string) ($settings->address ?? 'Số 250 Đường Đại Thắng, Phường Dương Kinh, Thành phố Hải Phòng, Việt Nam'));
        $sameAs = array_values(array_unique(array_filter([
            $settings->facebook ?? ($settings->facebook_url ?? 'https://www.facebook.com/HaiPhongTech.vn'),
            $settings->zalo ?? ($settings->zalo_url ?? 'https://zalo.me/0866555212'),
            $settings->youtube ?? null,
        ])));

        return compact('baseUrl', 'siteName', 'companyName', 'logoUrl', 'ogImage', 'email', 'hotline', 'address', 'sameAs');
    }

    /**
     * Trích xuất thông số kỹ thuật từ bảng HTML hoặc mảng attributes của sản phẩm thành PropertyValue[].
     */
    public static function extractProductSpecs(Product $product): array
    {
        $props = [];
        $seen = [];

        $addProp = static function (string $name, string $value) use (&$props, &$seen): void {
            $name = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $value = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($name === '' || $value === '') {
                return;
            }
            $lowerName = mb_strtolower($name, 'UTF-8');
            if (in_array($lowerName, ['thông số', 'đặc tính sản phẩm', 'attribute', 'parameter'], true)) {
                return;
            }
            if (isset($seen[$lowerName])) {
                return;
            }
            $seen[$lowerName] = true;
            $props[] = [
                '@type' => 'PropertyValue',
                'name'  => $name,
                'value' => $value,
            ];
        };

        if (!empty($product->sku)) {
            $addProp('Mã sản phẩm', (string) $product->sku);
        }
        if ($product->brand?->name) {
            $addProp('Thương hiệu', (string) $product->brand->name);
        }

        // Trích xuất từ bảng <table> trong content / specifications nếu có
        $htmlSource = (string) ($product->specifications ?? '') . "\n" . (string) ($product->content ?? '');
        if ($htmlSource !== '' && stripos($htmlSource, '<tr') !== false) {
            if (preg_match_all('/<tr[^>]*>\s*<t[hd][^>]*>(.*?)<\/t[hd]>\s*<t[hd][^>]*>(.*?)<\/t[hd]>/is', $htmlSource, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $addProp($m[1], $m[2]);
                    if (count($props) >= 25) {
                        break;
                    }
                }
            }
        }

        return $props;
    }

    /**
     * Schema JSON-LD chuẩn cho Trang Chi Tiết Sản Phẩm:
     * Organization + OnlineStore + WebSite + WebPage + BreadcrumbList + ImageObject + Product.
     */
    public static function forProduct(Product $product, array $ctx): array
    {
        $info = self::resolveBrandInfo($ctx['settings'] ?? null);
        $baseUrl = $info['baseUrl'];
        $productUrl = $ctx['productUrl'];
        $finalTitle = $ctx['finalTitle'];
        $description = $ctx['description'];
        $mainImage = $ctx['mainImage'];
        $galleryUrls = $ctx['galleryUrls'] ?: [$mainImage];
        $effectivePrice = (float) ($ctx['effectivePrice'] ?? 0);
        $breadcrumbItems = $ctx['breadcrumbItems'] ?? [];

        $publishedIso = $product->published_at
            ? $product->published_at->timezone('Asia/Ho_Chi_Minh')->toIso8601String()
            : ($product->created_at ? $product->created_at->timezone('Asia/Ho_Chi_Minh')->toIso8601String() : now('Asia/Ho_Chi_Minh')->toIso8601String());
        $modifiedIso = $product->updated_at
            ? $product->updated_at->timezone('Asia/Ho_Chi_Minh')->toIso8601String()
            : $publishedIso;

        $sku = trim((string) ($product->sku ?: ('HPT-' . $product->id)));
        $specs = self::extractProductSpecs($product);

        $productNode = [
            '@type'       => 'Product',
            '@id'         => $productUrl . '#product',
            'name'        => $product->name,
            'description' => $description,
            'sku'         => $sku,
            'mpn'         => $sku,
            'brand'       => [
                '@type' => 'Brand',
                'name'  => $product->brand?->name ?? $info['siteName'],
            ],
            'image'       => array_values(array_unique($galleryUrls)),
            'offers'      => [
                '@type'           => 'Offer',
                'priceCurrency'   => 'VND',
                'price'           => (string) ((int) round($effectivePrice)),
                'priceValidUntil' => now('Asia/Ho_Chi_Minh')->addYear()->format('Y-m-d'),
                'availability'    => 'https://schema.org/InStock',
                'itemCondition'   => 'https://schema.org/NewCondition',
                'url'             => $productUrl,
                'seller'          => ['@id' => $baseUrl . '#onlinestore'],
                'shippingDetails' => [
                    '@type'               => 'OfferShippingDetails',
                    'shippingRate'        => [
                        '@type'    => 'MonetaryAmount',
                        'value'    => '0',
                        'currency' => 'VND',
                    ],
                    'shippingDestination' => [
                        '@type'          => 'DefinedRegion',
                        'addressCountry' => 'VN',
                    ],
                    'deliveryTime'        => [
                        '@type'        => 'ShippingDeliveryTime',
                        'handlingTime' => [
                            '@type'    => 'QuantitativeValue',
                            'minValue' => 0,
                            'maxValue' => 1,
                            'unitCode' => 'd',
                        ],
                        'transitTime'  => [
                            '@type'    => 'QuantitativeValue',
                            'minValue' => 1,
                            'maxValue' => 3,
                            'unitCode' => 'd',
                        ],
                    ],
                ],
            ],
            'mainEntityOfPage' => ['@id' => $productUrl . '#webpage'],
        ];

        if (!empty($specs)) {
            $productNode['additionalProperty'] = $specs;
        }

        return [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'        => 'Organization',
                    '@id'          => $baseUrl . '#organization',
                    'name'         => $info['siteName'],
                    'url'          => $baseUrl,
                    'logo'         => $info['logoUrl'],
                    'email'        => $info['email'],
                    'address'      => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $info['address'],
                        'addressLocality' => 'Hải Phòng',
                        'addressRegion'   => 'Hải Phòng',
                        'postalCode'      => '180000',
                        'addressCountry'  => 'VN',
                    ],
                    'contactPoint' => [
                        [
                            '@type'       => 'ContactPoint',
                            'telephone'   => $info['hotline'],
                            'contactType' => 'customer service',
                        ],
                    ],
                ],
                [
                    '@type'                   => 'OnlineStore',
                    '@id'                     => $baseUrl . '#onlinestore',
                    'name'                    => $info['siteName'],
                    'url'                     => $baseUrl,
                    'hasMerchantReturnPolicy' => [
                        '@type'                => 'MerchantReturnPolicy',
                        'applicableCountry'    => 'VN',
                        'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                        'merchantReturnDays'   => 7,
                        'returnMethod'         => 'https://schema.org/ReturnByMail',
                        'returnFees'           => 'https://schema.org/FreeReturn',
                        'refundType'           => 'https://schema.org/FullRefund',
                    ],
                ],
                [
                    '@type'      => 'WebSite',
                    '@id'        => $baseUrl . '#website',
                    'url'        => $baseUrl . '/',
                    'name'       => $info['siteName'],
                    'publisher'  => ['@id' => $baseUrl . '#organization'],
                    'inLanguage' => 'vi-VN',
                ],
                [
                    '@type'              => 'WebPage',
                    '@id'                => $productUrl . '#webpage',
                    'url'                => $productUrl,
                    'name'               => $finalTitle,
                    'description'        => $description,
                    'datePublished'      => $publishedIso,
                    'dateModified'       => $modifiedIso,
                    'inLanguage'         => 'vi-VN',
                    'isPartOf'           => ['@id' => $baseUrl . '#website'],
                    'primaryImageOfPage' => ['@id' => $productUrl . '#primaryimage'],
                    'breadcrumb'         => ['@id' => $productUrl . '#breadcrumb'],
                ],
                [
                    '@type'           => 'BreadcrumbList',
                    '@id'             => $productUrl . '#breadcrumb',
                    'itemListElement' => $breadcrumbItems,
                ],
                [
                    '@type'   => 'ImageObject',
                    '@id'     => $productUrl . '#primaryimage',
                    'url'     => $mainImage,
                    'width'   => 600,
                    'height'  => 600,
                    'caption' => $product->name,
                ],
                $productNode,
            ],
        ];
    }

    /**
     * Schema JSON-LD chuẩn cho Trang Danh Mục Sản Phẩm & Trang Cửa Hàng:
     * Organization + WebSite + WebPage + LocalBusiness + BreadcrumbList + ItemList.
     */
    public static function forCatalogArchive(array $ctx): array
    {
        $info = self::resolveBrandInfo($ctx['settings'] ?? null);
        $baseUrl = $info['baseUrl'];
        $pageUrl = $ctx['url'];
        $pageName = $ctx['name'];
        $pageDesc = $ctx['description'] ?? '';
        $pageImage = $ctx['image'] ?? $info['ogImage'];
        $crumbItems = $ctx['breadcrumbs'] ?? [];
        $itemList = $ctx['itemList'] ?? [];
        $listName = $ctx['listName'] ?? ('Danh sách sản phẩm ' . $pageName);
        $datePublished = $ctx['datePublished'] ?? now('Asia/Ho_Chi_Minh')->format('Y-m-d');
        $dateModified = $ctx['dateModified'] ?? now('Asia/Ho_Chi_Minh')->format('Y-m-d');

        return [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'        => 'Organization',
                    '@id'          => $baseUrl . '#organization',
                    'name'         => $info['siteName'],
                    'image'        => $info['ogImage'],
                    'url'          => $baseUrl,
                    'logo'         => [
                        '@type'  => 'ImageObject',
                        'url'    => $info['logoUrl'],
                        'width'  => 600,
                        'height' => 200,
                    ],
                    'email'        => $info['email'],
                    'telephone'    => $info['hotline'],
                    'address'      => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $info['address'],
                        'addressLocality' => 'Hải Phòng',
                        'addressRegion'   => 'Hải Phòng',
                        'postalCode'      => '180000',
                        'addressCountry'  => 'VN',
                    ],
                    'contactPoint' => [
                        [
                            '@type'             => 'ContactPoint',
                            'telephone'         => $info['hotline'],
                            'contactType'       => 'customer service',
                            'availableLanguage' => ['Vietnamese'],
                            'areaServed'        => 'VN',
                        ],
                    ],
                    'sameAs'       => $info['sameAs'],
                    'makesOffer'   => [
                        '@type'           => 'OfferCatalog',
                        'name'            => 'Thiết bị điện & Tự động hóa công nghiệp ' . $info['siteName'],
                        'itemListElement' => [
                            '@type'       => 'Offer',
                            'itemOffered' => [
                                '@type' => 'Thing',
                                'name'  => 'PLC, Biến tần, Cảm biến, HMI, Servo, Rơ le công nghiệp chính hãng',
                                'url'   => WpUrl::shopUrl(),
                            ],
                        ],
                    ],
                ],
                [
                    '@type'           => 'WebSite',
                    '@id'             => $baseUrl . '#website',
                    'url'             => $baseUrl,
                    'name'            => $info['siteName'],
                    'alternateName'   => $info['companyName'],
                    'inLanguage'      => 'vi-VN',
                    'publisher'       => ['@id' => $baseUrl . '#organization'],
                    'potentialAction' => [
                        '@type'       => 'SearchAction',
                        'target'      => WpUrl::shopUrl() . '?q={search_term_string}',
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
                [
                    '@type'              => 'WebPage',
                    '@id'                => $pageUrl . '#webpage',
                    'url'                => $pageUrl,
                    'name'               => $pageName,
                    'description'        => $pageDesc,
                    'inLanguage'         => 'vi-VN',
                    'isPartOf'           => ['@id' => $baseUrl . '#website'],
                    'about'              => ['@id' => $baseUrl . '#organization'],
                    'breadcrumb'         => ['@id' => $pageUrl . '#breadcrumb'],
                    'primaryImageOfPage' => [
                        '@type' => 'ImageObject',
                        'url'   => $pageImage,
                    ],
                    'datePublished'      => $datePublished,
                    'dateModified'       => $dateModified,
                ],
                [
                    '@type'                     => 'LocalBusiness',
                    '@id'                       => $baseUrl . '#localbusiness',
                    'name'                      => $info['siteName'],
                    'image'                     => $info['ogImage'],
                    'logo'                      => [
                        '@type' => 'ImageObject',
                        'url'   => $info['logoUrl'],
                    ],
                    'url'                       => $baseUrl,
                    'telephone'                 => $info['hotline'],
                    'email'                     => $info['email'],
                    'priceRange'                => '₫₫',
                    'address'                   => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $info['address'],
                        'addressLocality' => 'Hải Phòng',
                        'addressRegion'   => 'Hải Phòng',
                        'postalCode'      => '180000',
                        'addressCountry'  => 'VN',
                    ],
                    'geo'                       => [
                        '@type'     => 'GeoCoordinates',
                        'latitude'  => '20.8449',
                        'longitude' => '106.6881',
                    ],
                    'openingHoursSpecification' => [
                        [
                            '@type'     => 'OpeningHoursSpecification',
                            'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
                            'opens'     => '08:00',
                            'closes'    => '17:30',
                        ],
                    ],
                    'sameAs'                    => $info['sameAs'],
                ],
                [
                    '@type'           => 'BreadcrumbList',
                    '@id'             => $pageUrl . '#breadcrumb',
                    'itemListElement' => $crumbItems,
                ],
                [
                    '@type'           => 'ItemList',
                    '@id'             => $pageUrl . '#itemlist',
                    'url'             => $pageUrl,
                    'name'            => $listName,
                    'itemListOrder'   => 'https://schema.org/ItemListOrderDescending',
                    'numberOfItems'   => count($itemList),
                    'itemListElement' => $itemList,
                ],
            ],
        ];
    }

    /**
     * Schema JSON-LD chuẩn ngành Kỹ thuật & Tự Động Hóa cho Trang Chi Tiết Bài Viết:
     * Organization + WebSite + WebPage + ImageObject + BreadcrumbList + TechArticle/BlogPosting.
     */
    public static function forPost(Post $post, array $ctx): array
    {
        $info = self::resolveBrandInfo($ctx['settings'] ?? null);
        $baseUrl = $info['baseUrl'];
        $postUrl = $ctx['postUrl'];
        $finalTitle = $ctx['finalTitle'];
        $description = $ctx['description'];
        $thumbUrl = $ctx['thumbUrl'];
        $authorName = $ctx['authorName'] ?: $info['siteName'];
        $publishedIso = $ctx['publishedTime'] ?: now('Asia/Ho_Chi_Minh')->toIso8601String();
        $modifiedIso = $ctx['modifiedTime'] ?: $publishedIso;

        $plainText = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $post->content)));
        $wordCount = $plainText !== '' ? count(preg_split('/\s+/u', $plainText)) : 0;

        $crumbItems = [
            [
                '@type'    => 'ListItem',
                'position' => 1,
                'item'     => ['@id' => $baseUrl . '/', 'name' => 'Trang chủ'],
            ],
            [
                '@type'    => 'ListItem',
                'position' => 2,
                'item'     => ['@id' => $baseUrl . '/tu-dong-hoa/', 'name' => 'Tự động hóa'],
            ],
        ];
        $pos = 3;
        if ($post->category) {
            $crumbItems[] = [
                '@type'    => 'ListItem',
                'position' => $pos++,
                'item'     => ['@id' => $baseUrl . '/' . trim($post->category->slug, '/') . '/', 'name' => $post->category->name],
            ];
        }
        $crumbItems[] = [
            '@type'    => 'ListItem',
            'position' => $pos,
            'item'     => ['@id' => $postUrl, 'name' => $post->title],
        ];

        $tagNames = $post->tags ? $post->tags->pluck('name')->filter()->values()->all() : [];
        $keywords = array_values(array_unique(array_filter(array_merge(
            $tagNames,
            [$post->category?->name, 'tự động hóa công nghiệp', 'thiết bị điện công nghiệp']
        ))));

        return [
            '@context' => 'https://schema.org',
            '@graph'   => [
                [
                    '@type'        => 'Organization',
                    '@id'          => $baseUrl . '#organization',
                    'name'         => $info['siteName'],
                    'url'          => $baseUrl,
                    'logo'         => [
                        '@type'  => 'ImageObject',
                        'url'    => $info['logoUrl'],
                        'width'  => 600,
                        'height' => 200,
                    ],
                    'email'        => $info['email'],
                    'address'      => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $info['address'],
                        'addressLocality' => 'Hải Phòng',
                        'addressRegion'   => 'Hải Phòng',
                        'postalCode'      => '180000',
                        'addressCountry'  => 'VN',
                    ],
                    'contactPoint' => [
                        [
                            '@type'             => 'ContactPoint',
                            'telephone'         => $info['hotline'],
                            'contactType'       => 'technical support',
                            'availableLanguage' => ['Vietnamese'],
                            'areaServed'        => 'VN',
                        ],
                    ],
                    'sameAs'       => $info['sameAs'],
                ],
                [
                    '@type'           => 'WebSite',
                    '@id'             => $baseUrl . '#website',
                    'url'             => $baseUrl . '/',
                    'name'            => $info['siteName'],
                    'publisher'       => ['@id' => $baseUrl . '#organization'],
                    'inLanguage'      => 'vi-VN',
                    'potentialAction' => [
                        '@type'       => 'SearchAction',
                        'target'      => WpUrl::shopUrl() . '?q={search_term_string}',
                        'query-input' => 'required name=search_term_string',
                    ],
                ],
                [
                    '@type'              => 'WebPage',
                    '@id'                => $postUrl . '#webpage',
                    'url'                => $postUrl,
                    'name'               => $finalTitle,
                    'description'        => $description,
                    'datePublished'      => $publishedIso,
                    'dateModified'       => $modifiedIso,
                    'inLanguage'         => 'vi-VN',
                    'isPartOf'           => ['@id' => $baseUrl . '#website'],
                    'primaryImageOfPage' => ['@id' => $postUrl . '#primaryimage'],
                    'breadcrumb'         => ['@id' => $postUrl . '#breadcrumb'],
                ],
                [
                    '@type'   => 'ImageObject',
                    '@id'     => $postUrl . '#primaryimage',
                    'url'     => $thumbUrl,
                    'width'   => 1200,
                    'height'  => 630,
                    'caption' => $post->title,
                ],
                [
                    '@type'           => 'BreadcrumbList',
                    '@id'             => $postUrl . '#breadcrumb',
                    'itemListElement' => $crumbItems,
                ],
                [
                    '@type'            => ['TechArticle', 'BlogPosting'],
                    '@id'              => $postUrl . '#article',
                    'headline'         => Str::limit($post->title, 110, ''),
                    'description'      => $description,
                    'url'              => $postUrl,
                    'inLanguage'       => 'vi-VN',
                    'articleSection'   => $post->category?->name ?? 'Tự động hóa công nghiệp',
                    'keywords'         => implode(', ', $keywords),
                    'wordCount'        => $wordCount,
                    'datePublished'    => $publishedIso,
                    'dateModified'     => $modifiedIso,
                    'image'            => ['@id' => $postUrl . '#primaryimage'],
                    'author'           => [
                        '@type'    => 'Person',
                        'name'     => $authorName,
                        'jobTitle' => 'Kỹ sư Tự động hóa',
                        'worksFor' => ['@id' => $baseUrl . '#organization'],
                    ],
                    'publisher'        => ['@id' => $baseUrl . '#organization'],
                    'mainEntityOfPage' => ['@id' => $postUrl . '#webpage'],
                    'about'            => [
                        '@type' => 'Thing',
                        'name'  => 'Thiết bị điện & Tự động hóa công nghiệp',
                    ],
                ],
            ],
        ];
    }
}
