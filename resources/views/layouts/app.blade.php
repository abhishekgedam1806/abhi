<?php
if (!isset($seo)) {
    $seo = (object)[
        'seo_title'       => $siteSetting->site_name,
        'seo_description' => $siteSetting->site_name,
        'seo_keywords'    => $siteSetting->site_name,
        'seo_other'       => '',
        'canonical'       => null,
        'robots'          => null,
    ];
}
// Robots: prefer $seo->robots if set; otherwise auto-detect staging vs production
if (!empty($seo->robots)) {
    $metaRobots = $seo->robots;
} else {
    $appUrl = rtrim(config('app.url', ''), '/');
    $metaRobots = (
        str_contains($appUrl, 'hostingersite.com') ||
        str_contains($appUrl, 'localhost') ||
        in_array(config('app.env'), ['local', 'staging', 'testing'])
    ) ? 'noindex,nofollow' : 'index,follow';
}
// Canonical: self-referencing on https://jobnbiz.com
$prodBase = rtrim(\App\Helpers\SeoHelper::PROD_DOMAIN, '/');
$reqPath = ltrim((string) request()->path(), '/');
$selfProdUrl = ($reqPath !== '' && $reqPath !== '/') ? "{$prodBase}/{$reqPath}" : "{$prodBase}/";
$langSuffix = request()->filled('lang') ? '?lang=' . urlencode((string) request('lang')) : '';
$metaCanonical = !empty($seo->canonical) ? $seo->canonical : ($selfProdUrl . $langSuffix);
?>
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="{{ (session('localeDir', 'ltr'))}}" dir="{{ (session('localeDir', 'ltr'))}}">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{__($seo->seo_title) }}</title>
    <meta name="description" content="{!! $seo->seo_description !!}">
    @if(!empty($seo->seo_keywords))
    <meta name="keywords" content="{{ $seo->seo_keywords }}">
    @endif
    <meta name="robots" content="{{ $metaRobots }}">
    <link rel="canonical" href="{{ $metaCanonical }}" />
    @if(!empty($seo->geo_meta))
    {!! $seo->geo_meta !!}
    @endif
    @if(!empty($seo->seo_other))
    {!! $seo->seo_other !!}
    @endif

    {{-- Global SEO & Tracking Scripts (Google Search Console, GTM, GA4, Meta Pixel) --}}
    @if(isset($siteSetting) && !empty($siteSetting->google_search_console_code))
    {!! $siteSetting->google_search_console_code !!}
    @endif
    @if(isset($siteSetting) && !empty($siteSetting->google_tag_manager_head))
    {!! $siteSetting->google_tag_manager_head !!}
    @endif
    @if(isset($siteSetting) && !empty($siteSetting->meta_pixel_code))
    {!! $siteSetting->meta_pixel_code !!}
    @endif
    @if(isset($siteSetting) && !empty($siteSetting->header_custom_scripts))
    {!! $siteSetting->header_custom_scripts !!}
    @endif

    {{-- Multilingual SEO hreflang Alternate Tags --}}
    @if(isset($siteLanguages) && count($siteLanguages) > 1)
        @foreach($siteLanguages as $sLang)
    <link rel="alternate" hreflang="{{ $sLang->iso_code }}" href="{{ $selfProdUrl }}?lang={{ $sLang->iso_code }}" />
        @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $selfProdUrl }}" />
    @endif

    @php
        $metaLogoFile = !empty($siteSetting->site_logo) ? $siteSetting->site_logo : '';
        if (!empty($metaLogoFile) && file_exists(public_path('sitesetting_images/thumb/' . $metaLogoFile))) {
            $metaLogoUrl = asset('sitesetting_images/thumb/' . $metaLogoFile);
        } elseif (!empty($metaLogoFile) && file_exists(public_path('sitesetting_images/' . $metaLogoFile))) {
            $metaLogoUrl = asset('sitesetting_images/' . $metaLogoFile);
        } else {
            $metaLogoUrl = asset('images/jobnbiz-logo.png');
        }
    @endphp
    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ $metaCanonical }}">
    <meta property="og:title" content="{{ __($seo->seo_title) }}">
    <meta property="og:description" content="{!! strip_tags($seo->seo_description) !!}">
    <meta property="og:site_name" content="{{ $siteSetting->site_name }}">
    <meta property="og:image" content="{{ $metaLogoUrl }}">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:url" content="{{ $metaCanonical }}">
    <meta name="twitter:title" content="{{ __($seo->seo_title) }}">
    <meta name="twitter:description" content="{!! strip_tags($seo->seo_description) !!}">
    <meta name="twitter:image" content="{{ $metaLogoUrl }}">

    <!-- Global WebSite & Organization JSON-LD Schema -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@graph": [
        {
          "@type": "WebSite",
          "@id": "{{ url('/') }}/#website",
          "url": "{{ url('/') }}",
          "name": {!! json_encode($siteSetting->site_name) !!},
          "description": {!! json_encode(strip_tags($seo->seo_description)) !!},
          "potentialAction": {
            "@type": "SearchAction",
            "target": {
              "@type": "EntryPoint",
              "urlTemplate": "{{ url('/jobs') }}?search={search_term_string}"
            },
            "query-input": "required name=search_term_string"
          },
          "inLanguage": "{{ app()->getLocale() }}"
        },
        {
          "@type": "Organization",
          "@id": "{{ url('/') }}/#organization",
          "name": {!! json_encode($siteSetting->site_name) !!},
          "url": "{{ url('/') }}",
          "logo": {
            "@type": "ImageObject",
            "url": "{{ $metaLogoUrl }}"
          },
          "contactPoint": {
            "@type": "ContactPoint",
            "telephone": "{{ $siteSetting->site_phone_primary }}",
            "contactType": "customer service",
            "email": "{{ $siteSetting->mail_to_address }}"
          }
        }
      ]
    }
    </script>

    <!-- Fav Icon & PWA Manifest -->
    @php
        $favVersion = '?v=' . (isset($siteSetting->updated_at) ? strtotime($siteSetting->updated_at) : '1');
        if (!empty($siteSetting->favicon)) {
            $favIconUrl = asset('sitesetting_images/' . $siteSetting->favicon);
        } else {
            $favIconUrl = asset('favicon.ico');
        }
    @endphp
    <link rel="shortcut icon" href="{{ $favIconUrl }}{{ $favVersion }}">
    <link rel="icon" type="image/x-icon" href="{{ $favIconUrl }}{{ $favVersion }}">
    <link rel="icon" type="image/png" href="{{ $favIconUrl }}{{ $favVersion }}">
    <link rel="apple-touch-icon" href="{{ $favIconUrl }}{{ $favVersion }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#2563EB">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ $siteSetting->site_name ?? 'JobNBiz' }}">
    <!-- Preconnect to Font Servers -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://fonts.gstatic.com">

    <!-- Fonts (Non-render-blocking with display=swap) -->
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Poppins:wght@600;700&display=swap">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Poppins:wght@600;700&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Poppins:wght@600;700&display=swap" rel="stylesheet"></noscript>

    <!-- Core Critical Stylesheets -->
    <link href="{{ asset('css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/font-awesome.css') }}" rel="stylesheet">
    <link href="{{ asset('css/main.css') }}?v=1.1" rel="stylesheet">
    <link href="{{ asset('css/apna-theme.css') }}?v=1.1" rel="stylesheet">

    <!-- Secondary / Component Styles (Asynchronous) -->
    <link href="{{ asset('css/owl.carousel.css') }}" rel="stylesheet" media="print" onload="this.media='all'">
    @if((session('localeDir', 'ltr') == 'rtl'))
    <link href="{{ asset('css/rtl-style.css') }}" rel="stylesheet">
    @endif
    @stack('styles')
</head>

<body>
    @if(isset($siteSetting) && !empty($siteSetting->google_tag_manager_body))
    {!! $siteSetting->google_tag_manager_body !!}
    @endif
    @yield('content')

    @php
        $isBusinessUser = Auth::check() && Auth::user()->isBusinessUser();
        $isJobSeeker = Auth::check() && Auth::user()->isJobSeeker();
        $isCompany = Auth::guard('company')->check();
        $isBusinessSection = Request::is('*business*') || Request::is('my-businesses*') || Request::is('add-business*') || Request::is('edit-business*') || Request::is('my-business-leads*');
    @endphp

    <!-- Mobile Bottom Navigation (Apna App Style) -->
    <div class="mobile-bottom-nav d-block d-md-none">
        @if($isBusinessUser || (!$isJobSeeker && !$isCompany && $isBusinessSection))
            {{-- DEDICATED BUSINESS PORTAL MOBILE BAR --}}
            <a href="{{url('/')}}" class="{{ Request::is('/') ? 'active' : '' }}">
                <i class="fa fa-home"></i><span>Home</span>
            </a>
            <a href="{{route('business.list')}}" class="{{ Request::is('businesses*') ? 'active' : '' }}">
                <i class="fa fa-compass"></i><span>Directory</span>
            </a>
            <a href="{{route('add.business')}}" class="{{ Request::is('add-business') ? 'active' : '' }}" style="color:#2563EB;">
                <i class="fa fa-plus-circle" style="font-size:20px;color:#2563EB;"></i><span>+ Business</span>
            </a>
            @if($isBusinessUser)
            <a href="{{route('business.dashboard')}}" class="{{ Request::is('business-dashboard') ? 'active' : '' }}">
                <i class="fa fa-tachometer"></i><span>Dashboard</span>
            </a>
            <a href="{{route('business.packages')}}" class="{{ Request::is('business-packages*') ? 'active' : '' }}">
                <i class="fa fa-credit-card"></i><span>Packages</span>
            </a>
            @else
            <a href="{{route('business.login')}}" class="{{ Request::is('login') ? 'active' : '' }}">
                <i class="fa fa-sign-in"></i><span>Login</span>
            </a>
            @endif
        @else
            {{-- JOB SEEKER & EMPLOYER PORTAL MOBILE BAR --}}
            <a href="{{url('/')}}" class="{{ Request::is('/') ? 'active' : '' }}">
                <i class="fa fa-home"></i><span>Home</span>
            </a>
            <a href="{{url('/jobs')}}" class="{{ Request::is('jobs') ? 'active' : '' }}">
                <i class="fa fa-briefcase"></i><span>Jobs</span>
            </a>
            @if($isJobSeeker)
            <a href="{{route('home')}}" class="{{ Request::is('home') ? 'active' : '' }}">
                <i class="fa fa-tachometer"></i><span>Dashboard</span>
            </a>
            @elseif($isCompany)
            <a href="{{route('post.job')}}">
                <i class="fa fa-plus-circle"></i><span>Post Job</span>
            </a>
            @else
            <a href="{{route('login')}}" class="{{ Request::is('login') ? 'active' : '' }}">
                <i class="fa fa-sign-in"></i><span>Login</span>
            </a>
            @endif
            <a href="{{url('/companies')}}">
                <i class="fa fa-building"></i><span>Companies</span>
            </a>
        @endif
    </div>

    <!-- Scroll to Top Button -->
    <div class="scroll-top-btn" id="scrollTopBtn" onclick="window.scrollTo({top:0,behavior:'smooth'})">
        <i class="fa fa-arrow-up"></i>
    </div>
    <!-- Optimized Core JavaScript -->
    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/popper.js') }}" defer></script>
    <script src="{{ asset('js/bootstrap.min.js') }}" defer></script>
    <script src="{{ asset('js/owl.carousel.js') }}" defer></script>
    <script src="{{ asset('admin_assets/global/plugins/Bootstrap-3-Typeahead/bootstrap3-typeahead.min.js') }}" defer></script>
    @stack('scripts')
    <!-- Custom js -->
    <script src="{{ asset('js/script.js') }}" defer></script>

    <style>
    .pwd-field-wrap {
        position: relative !important;
        display: block !important;
        width: 100% !important;
    }
    .pwd-field-wrap input.form-control {
        padding-right: 44px !important;
    }
    /* Hide native browser password reveal eye icon (Edge, Chrome, Safari) */
    input[type="password"]::-ms-reveal,
    input[type="password"]::-ms-clear {
        display: none !important;
    }
    input[type="password"]::-webkit-contacts-auto-fill-button,
    input[type="password"]::-webkit-credentials-auto-fill-button {
        visibility: hidden !important;
        display: none !important;
        pointer-events: none !important;
        height: 0 !important;
        width: 0 !important;
        margin: 0 !important;
    }
    .btn-pwd-eye {
        position: absolute !important;
        right: 12px !important;
        top: 50% !important;
        transform: translateY(-50%) !important;
        background: transparent !important;
        border: none !important;
        padding: 6px !important;
        color: #94A3B8 !important;
        cursor: pointer !important;
        font-size: 16px !important;
        line-height: 1 !important;
        outline: none !important;
        z-index: 10 !important;
        transition: color 0.15s ease, transform 0.15s ease !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .btn-pwd-eye:hover {
        color: #2563EB !important;
        transform: translateY(-50%) scale(1.1) !important;
    }
    .btn-pwd-eye.active {
        color: #2563EB !important;
    }
    </style>

    <script type="text/JavaScript">
        function togglePasswordVisibility(btn) {
            var $btn = btn ? $(btn) : $('.btn-pwd-eye, #password_toggle_icon').first();
            var wrapper = $btn.closest('.pwd-field-wrap');
            if (!wrapper.length) wrapper = $btn.parent();
            var input = wrapper.find('input').first();
            if (!input.length) input = $('#password_field, input[type="password"], input[type="text"]').first();
            var icon = $btn.is('i') ? $btn : $btn.find('i');
            
            if (input.length) {
                if (input.attr('type') === 'password') {
                    input.attr('type', 'text');
                    icon.removeClass('fa-eye-slash').addClass('fa-eye');
                    $btn.addClass('active').attr('title', 'Hide Password');
                } else {
                    input.attr('type', 'password');
                    icon.removeClass('fa-eye').addClass('fa-eye-slash');
                    $btn.removeClass('active').attr('title', 'Show Password');
                }
            }
        }

        function initPasswordToggles() {
            $('input[type="password"]').each(function() {
                var $input = $(this);
                // Avoid double wrapping if already wrapped or already has any eye button
                if ($input.parent().hasClass('pwd-field-wrap') || 
                    $input.siblings('.btn-pwd-eye').length > 0 || 
                    $input.parent().find('button, i.fa-eye, i.fa-eye-slash').length > 0) {
                    return;
                }
                $input.wrap('<div class="pwd-field-wrap"></div>');
                var $eyeBtn = $('<button type="button" class="btn-pwd-eye" onclick="togglePasswordVisibility(this)" tabindex="-1" title="Show Password"><i class="fa fa-eye-slash"></i></button>');
                $input.after($eyeBtn);
            });
        }

        $(document).ready(function(){
            initPasswordToggles();
            if (typeof $.fn.scrollTo === 'function' && $('.has-error').length > 0) {
                $(document).scrollTo('.has-error', 1000);
            }

            // Scroll to top button
            window.addEventListener('scroll', function() {
                var btn = document.getElementById('scrollTopBtn');
                if (btn) {
                    if (window.scrollY > 300) {
                        btn.classList.add('visible');
                    } else {
                        btn.classList.remove('visible');
                    }
                }
            });
        });
        function showProcessingForm(btn_id){
            $("#"+btn_id).val( 'Processing .....' );
            $("#"+btn_id).attr('disabled','disabled');
        }

        // ✅ Scroll to top on every page load & navigation
        window.addEventListener('load', function () {
            window.scrollTo({ top: 0, behavior: 'instant' });
        });

        // ✅ History back/forward button pe bhi top pe jao
        window.addEventListener('pageshow', function (e) {
            window.scrollTo({ top: 0, behavior: 'instant' });
        });

        // 📲 PWA Service Worker Registration & Smart Install Banner
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('/sw.js').then(function(reg) {
                    console.log('JobNBiz PWA ServiceWorker registered: ', reg.scope);
                }).catch(function(err) {
                    console.log('JobNBiz PWA ServiceWorker registration failed: ', err);
                });
            });
        }

        // PWA Install Prompt Handler
        var deferredPrompt;
        window.addEventListener('beforeinstallprompt', function(e) {
            e.preventDefault();
            deferredPrompt = e;
            
            // Show Mobile Bottom Banner after 1.5s
            if (!sessionStorage.getItem('pwa_prompt_dismissed')) {
                setTimeout(function() {
                    var installBanner = document.getElementById('pwaInstallBanner');
                    if (installBanner) installBanner.style.display = 'flex';
                }, 1500);
            }
        });

        // Detect iOS
        var isIos = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
        var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;

        if (isIos && !isStandalone && !sessionStorage.getItem('pwa_prompt_dismissed')) {
            setTimeout(function() {
                var installBanner = document.getElementById('pwaInstallBanner');
                if (installBanner) installBanner.style.display = 'flex';
            }, 2000);
        }

        function installPwaApp() {
            var installBanner = document.getElementById('pwaInstallBanner');
            if (installBanner) installBanner.style.display = 'none';

            if (deferredPrompt) {
                deferredPrompt.prompt();
                deferredPrompt.userChoice.then(function(choiceResult) {
                    deferredPrompt = null;
                });
            } else if (isIos) {
                alert("📲 To install on iPhone/iPad:\n1. Tap the Share button at the bottom of Safari (⎋)\n2. Tap 'Add to Home Screen' (+)");
            } else {
                alert("📲 To install this App:\nTap the 3 dots (⋮) in your browser menu and tap 'Install app' or 'Add to Home screen'.");
            }
        }

        function dismissPwaPrompt() {
            var installBanner = document.getElementById('pwaInstallBanner');
            if (installBanner) installBanner.style.display = 'none';
            sessionStorage.setItem('pwa_prompt_dismissed', '1');
        }
    </script>

    <!-- PWA Install Banner on Mobile -->
    <div id="pwaInstallBanner" style="display: none; position: fixed; bottom: 16px; left: 16px; right: 16px; max-width: 480px; margin: 0 auto; background: #FFFFFF; border: 1.5px solid #2563EB; border-radius: 14px; padding: 12px 16px; box-shadow: 0 10px 30px rgba(37,99,235,0.2); z-index: 999999; align-items: center; justify-content: space-between; gap: 12px; font-family: 'Inter', sans-serif;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <img src="{{ asset('images/pwa/icon-192.png') }}" alt="JobNBiz mobile app icon" width="40" height="40" loading="lazy" style="width: 40px; height: 40px; border-radius: 8px; flex-shrink: 0;">
            <div>
                <div style="font-size: 13.5px; font-weight: 700; color: #0F172A; line-height: 1.2;">Install JobNBiz App</div>
                <div style="font-size: 11.5px; color: #64748B; margin-top: 2px;">Fast access & instant job notifications</div>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 6px;">
            <button type="button" onclick="installPwaApp()" style="background: #2563EB; color: #FFFFFF; border: none; border-radius: 6px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Install</button>
            <button type="button" onclick="dismissPwaPrompt()" style="background: transparent; color: #94A3B8; border: none; font-size: 16px; cursor: pointer; padding: 4px 6px;">&times;</button>
        </div>
    </div>
    @if(isset($siteSetting) && !empty($siteSetting->footer_custom_scripts))
    {!! $siteSetting->footer_custom_scripts !!}
    @endif
</body>

</html>