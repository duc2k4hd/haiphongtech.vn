@extends('clients.layouts.master')

@php
    $brandName = $settings->name ?? 'Hải Phòng Tech';
    $companyName = $settings->company ?? 'CÔNG TY TNHH HẢI PHÒNG TECH';
    $finalPostTitle = $post->meta_title ?: ($post->title . ' - ' . $brandName);
    $pageDesc = $post->meta_description ?: ($post->summary ?: Str::limit(trim(strip_tags((string) $post->content)), 160));
    $postRobots = $post->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large';
    $isNoIndex = str_contains(strtolower($postRobots), 'noindex');
    $postPath = '/' . trim($post->slug, '/') . '/';
    $postCanonical = !$isNoIndex
        ? \App\Support\WpUrl::absolute($post->canonical_url ?: $postPath)
        : '';
    $thumb = $post->thumbnailMedia->first();
    $thumbUrl = !empty($post->og_image)
        ? \App\Support\WpUrl::absolute($post->og_image)
        : ($thumb ? \App\Support\WpUrl::absolute($thumb->url) : \App\Support\WpUrl::absolute($settings->og_image ?? '/wp-content/uploads/2025/03/logo-hai-phong-tech.webp'));
    $authorName = $post->author_display_name ?: ($post->author->name ?? $brandName);
    $publishedTime = $post->published_at ? $post->published_at->toIso8601String() : optional($post->created_at)->toIso8601String();
    $modifiedTime = ($post->source_modified_at ?: $post->updated_at ?: $post->published_at)?->toIso8601String() ?? $publishedTime;
    $adaptedSchema = \App\Support\WpUrl::adaptSchemaJson($post->schema_json);
    $hotlineRaw = preg_replace('/[^0-9]/', '', $settings->phone ?? ($settings->hotline ?? '0866555212'));
    $hotlineDisplay = $settings->hotline ?? '0866.555.212';
    $postFullUrl = \App\Support\WpUrl::absolute($postPath);
    $thumbUrlAbs = \App\Support\WpUrl::absolute($thumbUrl);
    $thumbMime = \App\Support\SeoSchemaBuilder::detectImageMime($thumbUrlAbs);
    $wordCount = str_word_count(strip_tags((string) $post->content));
    $readingMins = max(1, (int) ceil($wordCount / 220));
    $postSchemaGraph = \App\Support\SeoSchemaBuilder::forPost($post, [
        'settings'      => $settings ?? null,
        'postUrl'       => $postFullUrl,
        'finalTitle'    => $finalPostTitle,
        'description'   => $pageDesc,
        'thumbUrl'      => $thumbUrlAbs,
        'authorName'    => $authorName,
        'publishedTime' => $publishedTime,
        'modifiedTime'  => $modifiedTime,
    ]);
@endphp

@section('title', $finalPostTitle)

@push('meta')
    @if($pageDesc !== '')
        <meta name="description" content="{{ $pageDesc }}">
    @endif
    <meta name="robots" content="{{ $postRobots }}">

    @if($postCanonical !== '')
        <link rel="canonical" href="{{ $postCanonical }}">
        <link rel="alternate" hreflang="vi" href="{{ $postCanonical }}">
        <link rel="alternate" hreflang="x-default" href="{{ $postCanonical }}">
    @endif

    <meta property="og:locale" content="vi_VN">
    <meta property="og:type" content="{{ $post->og_type ?: 'article' }}">
    <meta property="og:title" content="{{ $post->og_title ?: $finalPostTitle }}">
    @if($pageDesc !== '' || !empty($post->og_description))
        <meta property="og:description" content="{{ $post->og_description ?: $pageDesc }}">
    @endif
    <meta property="og:url" content="{{ $postFullUrl }}">
    <meta property="og:site_name" content="{{ $brandName }}">
    @if($modifiedTime)
        <meta property="og:updated_time" content="{{ $modifiedTime }}">
    @endif
    <meta property="og:image" content="{{ $thumbUrlAbs }}">
    <meta property="og:image:secure_url" content="{{ $thumbUrlAbs }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $post->title }}">
    <meta property="og:image:type" content="{{ $thumbMime }}">
    @if($publishedTime)
        <meta property="article:published_time" content="{{ $publishedTime }}">
    @endif
    @if($modifiedTime)
        <meta property="article:modified_time" content="{{ $modifiedTime }}">
    @endif
    @if($post->category)
        <meta property="article:section" content="{{ $post->category->name }}">
    @endif

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $post->og_title ?: $finalPostTitle }}">
    @if($pageDesc !== '')
        <meta name="twitter:description" content="{{ $pageDesc }}">
    @endif
    <meta name="twitter:image" content="{{ $thumbUrlAbs }}">
    <meta name="twitter:label1" content="Tác giả">
    <meta name="twitter:data1" content="{{ $authorName }}">
    <meta name="twitter:label2" content="Thời gian đọc">
    <meta name="twitter:data2" content="{{ $readingMins }} phút">

    <script type="application/ld+json">{!! json_encode($postSchemaGraph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}</script>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('clients/css/blogs.css') }}?v={{ file_exists(public_path('clients/css/blogs.css')) ? filemtime(public_path('clients/css/blogs.css')) : '1.0' }}">
    <link rel="stylesheet" href="{{ asset('clients/css/wp-content.css') }}?v={{ file_exists(public_path('clients/css/wp-content.css')) ? filemtime(public_path('clients/css/wp-content.css')) : '1.0' }}">
@endpush

@push('scripts')
    <script src="{{ asset('clients/js/wp-content.js') }}?v={{ file_exists(public_path('clients/js/wp-content.js')) ? filemtime(public_path('clients/js/wp-content.js')) : '1.0' }}" defer></script>
@endpush

@section('content')
    <div class="misutech_blog_page">
        <nav class="misutech_blog_breadcrumb" aria-label="Breadcrumb">
            <div class="misutech_home_container">
                <ol class="misutech_blog_breadcrumb_list">
                    <li><a href="/">Trang chủ</a></li>
                    <li class="separator">»</li>
                    <li><a href="/tu-dong-hoa/">Tự động hóa</a></li>
                    @if($post->category)
                        <li class="separator">»</li>
                        <li><a href="/{{ $post->category->slug }}/">{{ $post->category->name }}</a></li>
                    @endif
                    <li class="separator">»</li>
                    <li class="current" aria-current="page">{{ Str::limit($post->title, 55) }}</li>
                </ol>
            </div>
        </nav>

        <div class="misutech_home_container misutech_blog_layout">
            <main class="misutech_blog_main">
                <article class="misutech_blog_detail_card">
                    <header class="blog_detail_header">
                        @if($post->categories && $post->categories->isNotEmpty())
                            @foreach($post->categories as $pCat)
                                <a href="/{{ $pCat->slug }}/" class="blog_detail_tag">{{ $pCat->name }}</a>
                            @endforeach
                        @elseif($post->category)
                            <a href="/{{ $post->category->slug }}/" class="blog_detail_tag">{{ $post->category->name }}</a>
                        @endif

                        <h1 class="blog_detail_title">{{ $post->title }}</h1>

                        <div class="blog_detail_meta">
                            <span class="meta_item author">
                                {{ $authorName }}
                            </span>
                            <span class="meta_dot">•</span>
                            <span class="meta_item date">
                                {{ $post->published_at ? $post->published_at->format('d/m/Y') : '' }}
                            </span>
                        </div>
                    </header>

                    @if($thumb)
                        <div class="blog_detail_featured_image">
                            <img src="{{ $thumb->url }}" alt="{{ $thumb->alt ?: $post->title }}" loading="lazy">
                        </div>
                    @endif

                    @php
                        $cleanedContent = (string) $post->content;
                        // Thay thế shortcode [hptech_products ...] bằng thanh thông tin sản phẩm liên quan gọn gàng
                        $cleanedContent = preg_replace_callback('/\[hptech_products(?:\s+category="([^"]*)")?(?:\s+limit="(\d*)")?[^\]]*\]/i', function($matches) {
                            $catSlug = trim($matches[1] ?? '');
                            $shopUrl = $catSlug ? "/{$catSlug}/" : "/cua-hang/";
                            return '<div class="hpt_content_product_callout">
                                <div class="hpt_callout_body">
                                    <strong class="hpt_callout_title">Sản phẩm liên quan:</strong>
                                    <span class="hpt_callout_desc">Thiết bị & phụ kiện công nghiệp chính hãng tại kho Hải Phòng Tech.</span>
                                </div>
                                <a href="' . e($shopUrl) . '" class="hpt_callout_btn">Xem sản phẩm →</a>
                            </div>';
                        }, $cleanedContent);

                        // Làm sạch các thẻ shortcode WordPress chưa render nếu có
                        $cleanedContent = preg_replace('/\[\/?(?:caption|gallery|audio|video)[^\]]*\]/i', '', $cleanedContent);
                    @endphp

                    <div class="misutech_blog_content hpt_wp_entry_content" id="blogContent">
                        {!! $cleanedContent !!}
                    </div>

                    @if($post->tags && $post->tags->isNotEmpty())
                        <div class="hpt_post_tags_bar" aria-label="Thẻ bài viết">
                            <span class="hpt_post_tags_label">Thẻ:</span>
                            @foreach($post->tags as $tg)
                                <a href="/tag/{{ $tg->slug }}/" class="hpt_post_tag_chip" rel="tag">{{ $tg->name }}</a>
                            @endforeach
                        </div>
                    @endif

                    <div class="blog_detail_share_bar">
                        <span class="share_lbl">Chia sẻ bài viết:</span>
                        <div class="share_buttons">
                            <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode(\App\Support\WpUrl::absolute($postPath)) }}" target="_blank" rel="noopener noreferrer" class="btn_share fb">
                                Facebook
                            </a>
                            <a href="https://zalo.me/share?url={{ urlencode(\App\Support\WpUrl::absolute($postPath)) }}" target="_blank" rel="noopener noreferrer" class="btn_share zalo">
                                Zalo
                            </a>
                        </div>
                    </div>
                </article>

                @if($relatedPosts->isNotEmpty())
                    <section class="misutech_related_posts_section">
                        <h3 class="related_section_title">Bài viết liên quan cùng chuyên mục</h3>
                        <div class="related_posts_grid">
                            @foreach($relatedPosts as $rel)
                                @php
                                    $relThumb = $rel->thumbnailMedia->first();
                                    $relThumbUrl = $relThumb ? $relThumb->url : '/wp-content/uploads/2025/03/logo-hai-phong-tech.webp';
                                    $relHref = '/' . trim($rel->slug, '/') . '/';
                                @endphp
                                <article class="related_post_card">
                                    <a href="{{ $relHref }}" class="rel_thumb">
                                        <img src="{{ $relThumbUrl }}" alt="{{ $rel->title }}" loading="lazy" decoding="async">
                                    </a>
                                    <div class="rel_info">
                                        <span class="rel_date">{{ $rel->published_at ? $rel->published_at->format('d/m/Y') : '' }}</span>
                                        <h4 class="rel_title">
                                            <a href="{{ $relHref }}" title="{{ $rel->title }}">{{ $rel->title }}</a>
                                        </h4>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            </main>

            <aside class="misutech_blog_sidebar">
                <div class="sidebar_widget">
                    <h3 class="widget_title">Tìm kiếm bài viết</h3>
                    <form action="/tu-dong-hoa/" method="GET" class="sidebar_search_form">
                        <input type="text" name="q" placeholder="Nhập từ khóa tìm kiếm...">
                        <button type="submit" aria-label="Tìm kiếm">🔍</button>
                    </form>
                </div>

                <div class="sidebar_widget">
                    <h3 class="widget_title">Chuyên mục bài viết</h3>
                    <ul class="sidebar_cat_list">
                        <li>
                            <a href="/tu-dong-hoa/"><span>Tất cả bài viết</span></a>
                        </li>
                        @foreach($categories as $cat)
                            <li>
                                <a href="/{{ $cat->slug }}/" class="{{ ($post->category && $post->category->id === $cat->id) ? 'active' : '' }}">
                                    <span>{{ $cat->name }}</span>
                                    <span class="cat_count">{{ $cat->posts_count }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if($recentPosts->isNotEmpty())
                    <div class="sidebar_widget">
                        <h3 class="widget_title">Bài viết mới nhất</h3>
                        <div class="sidebar_recent_list">
                            @foreach($recentPosts->take(5) as $rec)
                                @php
                                    $rThumb = $rec->thumbnailMedia->first();
                                    $rThumbUrl = $rThumb ? $rThumb->url : '/wp-content/uploads/2025/03/logo-hai-phong-tech.webp';
                                    $recHref = '/' . trim($rec->slug, '/') . '/';
                                @endphp
                                <article class="sidebar_recent_item">
                                    <a href="{{ $recHref }}" class="recent_thumb">
                                        <img src="{{ $rThumbUrl }}" alt="{{ $rec->title }}" loading="lazy" decoding="async">
                                    </a>
                                    <div class="recent_info">
                                        <h4 class="recent_title">
                                            <a href="{{ $recHref }}">{{ $rec->title }}</a>
                                        </h4>
                                        <span class="recent_date">{{ $rec->published_at ? $rec->published_at->format('d/m/Y') : '' }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="sidebar_widget sidebar_cta_box">
                    <span class="cta_icon">⚡</span>
                    <h4>Tư vấn giải pháp kỹ thuật</h4>
                    <p>Đội ngũ kỹ sư tự động hóa {{ $brandName }} sẵn sàng hỗ trợ kỹ thuật và giải pháp tối ưu cho nhà máy.</p>
                    <a href="tel:{{ $hotlineRaw }}" class="btn_sidebar_call">Hotline: {{ $hotlineDisplay }}</a>
                </div>
            </aside>
        </div>
    </div>
@endsection
