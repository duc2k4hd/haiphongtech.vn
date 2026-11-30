@if(isset($partnerBrands) && $partnerBrands->isNotEmpty())
<section class="misutech_home_partners" aria-labelledby="misutech_home_partners_title">
    <div class="misutech_home_container">
        <header class="misutech_home_partners_header">
            <h2 class="misutech_home_partners_title" id="misutech_home_partners_title">
                CÁC ĐỐI TÁC CỦA CHÚNG TÔI
            </h2>
            <span class="misutech_home_partners_divider" aria-hidden="true"></span>
        </header>

        <div class="misutech_home_partners_slider" data-partners-slider>
            <button class="misutech_home_partners_nav misutech_home_partners_prev" type="button"
                aria-label="Xem đối tác trước" data-partners-prev>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="15 18 9 12 15 6"></polyline>
                </svg>
            </button>

            <div class="misutech_home_partners_viewport" data-partners-viewport>
                <div class="misutech_home_partners_track" data-partners-track>
                    @foreach ($partnerBrands->chunk(12) as $pageIndex => $brandChunk)
                        <div class="misutech_home_partners_page" data-partners-page="{{ $pageIndex }}">
                            @foreach ($brandChunk as $brand)
                                @php
                                    $brandLogoUrl = null;
                                    if (!empty($brand->logo)) {
                                        $brandLogoUrl = Str::startsWith($brand->logo, ['http://', 'https://', '/'])
                                            ? $brand->logo
                                            : asset('storage/clients/imgs/brands/' . ltrim($brand->logo, '/'));
                                    }
                                @endphp
                                <a href="{{ \App\Support\WpUrl::brandUrl($brand->slug) }}"
                                    class="misutech_home_partner_card"
                                    title="Thiết bị {{ $brand->name }} chính hãng">
                                    @if ($brandLogoUrl)
                                        <img src="{{ $brandLogoUrl }}"
                                            alt="{{ $brand->name }}"
                                            width="140"
                                            height="56"
                                            loading="lazy"
                                            decoding="async"
                                            class="misutech_home_partner_logo">
                                    @else
                                        <span class="misutech_home_partner_wordmark">
                                            <span class="misutech_home_partner_name">{{ $brand->name }}</span>
                                            <span class="misutech_home_partner_tag">CHÍNH HÃNG</span>
                                        </span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>

            <button class="misutech_home_partners_nav misutech_home_partners_next" type="button"
                aria-label="Xem đối tác tiếp theo" data-partners-next>
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </button>
        </div>

        <div class="misutech_home_partners_footer">
            @if ($partnerBrands->count() > 12)
                <div class="misutech_home_partners_dots" data-partners-dots aria-label="Chọn trang đối tác">
                    @foreach ($partnerBrands->chunk(12) as $dotIndex => $chunk)
                        <button type="button"
                            class="misutech_home_partners_dot"
                            data-partners-dot="{{ $dotIndex }}"
                            aria-current="{{ $dotIndex === 0 ? 'true' : 'false' }}"
                            aria-label="Trang đối tác {{ $dotIndex + 1 }}"></button>
                    @endforeach
                </div>
            @endif
            <a class="misutech_home_partners_all_link" href="{{ route('brands.index') }}">
                Xem tất cả {{ $partnerBrands->count() }} thương hiệu đối tác ›
            </a>
        </div>
    </div>
</section>
@endif
