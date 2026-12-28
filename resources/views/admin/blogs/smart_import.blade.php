@extends('admin.layouts.admin_layout')

@section('content')
<style>
.smart-import-wrap {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: #1E293B;
    padding: 10px 0 40px 0;
}
.blog-breadcrumb {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: #94A3B8;
    margin-bottom: 20px;
    font-weight: 500;
}
.blog-breadcrumb a { color: #64748B; text-decoration: none; }
.blog-breadcrumb a:hover { color: #2563EB; }
.blog-breadcrumb i { font-size: 9px; color: #CBD5E1; }

.card-box {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.02);
}
.card-box-title {
    font-size: 15px;
    font-weight: 700;
    color: #0F172A;
    margin: 0 0 14px 0;
    padding-bottom: 10px;
    border-bottom: 1px solid #F1F5F9;
    display: flex;
    align-items: center;
    gap: 8px;
}
.drop-zone {
    border: 2px dashed #93C5FD;
    background: #F8FAFC;
    border-radius: 12px;
    padding: 24px 18px;
    text-align: center;
    cursor: pointer;
    transition: all 0.15s ease;
}
.drop-zone.drag-over {
    border-color: #2563EB;
    background: #EFF6FF;
}
.form-label-custom {
    font-size: 13px;
    font-weight: 700;
    color: #334155;
    margin-bottom: 6px;
    display: block;
}
.form-control-custom {
    width: 100%;
    border: 1.5px solid #E2E8F0;
    border-radius: 8px;
    padding: 9px 12px;
    font-size: 13.5px;
    color: #0F172A;
    outline: none;
    background: #FFFFFF;
}
.form-control-custom:focus {
    border-color: #2563EB;
    box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
}
.file-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #EFF6FF;
    border: 1px solid #BFDBFE;
    color: #1E40AF;
    font-size: 12px;
    font-weight: 600;
    padding: 4px 10px;
    border-radius: 20px;
    margin: 4px 4px 0 0;
}
</style>

<div class="page-content-wrapper">
    <div class="page-content">
        <div class="smart-import-wrap">

            <div class="blog-breadcrumb">
                <a href="{{ route('admin.home') }}"><i class="fa fa-home"></i> Dashboard</a>
                <i class="fa fa-chevron-right"></i>
                <a href="{{ route('blog') }}">Manage Blogs</a>
                <i class="fa fa-chevron-right"></i>
                <span style="color: #0F172A; font-weight: 700;">Smart Blog Importer</span>
            </div>

            @include('flash::message')
            @if($errors->any())
            <div class="alert alert-danger" style="border-radius: 10px;">
                <ul style="margin: 0; padding-left: 18px;">
                    @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h1 style="font-size: 22px; font-weight: 800; color: #0F172A; margin: 0 0 4px 0;">
                        <i class="fa fa-magic text-success"></i> Smart Blog Importer
                    </h1>
                    <p style="font-size: 13.5px; color: #64748B; margin: 0;">
                        Upload one or multiple <code>.md</code> / <code>.txt</code> / <code>.html</code> files or paste raw content — Title, Slug, Meta Title, Meta Description, Keywords, Clean HTML (tables, lists, headings) are extracted automatically.
                    </p>
                </div>
                <a href="{{ route('blog') }}" class="btn btn-default" style="border-radius: 8px; font-weight: 600;">
                    <i class="fa fa-arrow-left"></i> Back to All Blogs
                </a>
            </div>

            <form id="formSmartImport" method="POST" action="{{ route('admin.blog.smart_import.store') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="action_type" id="smart_action_type" value="draft">

                <div class="row">
                    <!-- LEFT COLUMN: FILES & CONTENT -->
                    <div class="col-lg-7 col-12">

                        <!-- 1. Multi-file upload -->
                        <div class="card-box">
                            <h3 class="card-box-title"><i class="fa fa-cloud-upload text-primary"></i> 1. Upload Article File(s)</h3>
                            <div class="drop-zone" id="articleDropZone" onclick="document.getElementById('article_files').click();">
                                <i class="fa fa-file-text-o text-primary" style="font-size: 32px; margin-bottom: 8px;"></i>
                                <div style="font-weight: 700; font-size: 14px; color: #0F172A;">Click or drag &amp; drop <code>.md</code>, <code>.txt</code>, or <code>.html</code> file(s)</div>
                                <div style="font-size: 12px; color: #64748B; margin-top: 4px;">Supports selecting multiple files at once for bulk import. YAML frontmatter, bold SEO headers, tables &amp; editorial notes are handled automatically.</div>
                            </div>
                            <input type="file" name="article_files[]" id="article_files" multiple accept=".md,.markdown,.txt,.html,.htm" style="display: none;">
                            <div id="selectedFilesList" style="margin-top: 10px;"></div>
                        </div>

                        <!-- 2. Or paste content -->
                        <div class="card-box">
                            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #F1F5F9; padding-bottom: 10px; margin-bottom: 14px;">
                                <h3 style="font-size: 15px; font-weight: 700; color: #0F172A; margin: 0; display: flex; align-items: center; gap: 8px;">
                                    <i class="fa fa-paste text-primary"></i> 2. Or Paste Markdown / HTML Content
                                </h3>
                                <button type="button" id="btnPreviewImport" class="btn btn-sm btn-default" style="border-radius: 7px; font-weight: 700;">
                                    <i class="fa fa-eye text-primary"></i> Preview Extracted Fields
                                </button>
                            </div>
                            <textarea name="raw_content" id="raw_content" rows="12" class="form-control-custom" placeholder="Paste your entire .md blog draft (including frontmatter/meta header + body) or raw HTML here...">{{ old('raw_content') }}</textarea>
                        </div>

                        <!-- Live Preview Box -->
                        <div class="card-box" id="previewBox" style="display: none; border-color: #BFDBFE; background: #F8FAFC;">
                            <h3 class="card-box-title"><i class="fa fa-check-circle text-success"></i> Extracted Preview</h3>
                            <div id="previewContent"></div>
                        </div>

                        <!-- 3. Optional Manual Overrides (single post) -->
                        <div class="card-box">
                            <h3 class="card-box-title"><i class="fa fa-sliders text-primary"></i> 3. Optional Field Overrides (for single file or pasted post)</h3>
                            <p style="font-size: 12px; color: #64748B; margin-top: -6px; margin-bottom: 14px;">Leave any field empty to auto-extract it from the uploaded file or pasted content.</p>

                            <div class="row">
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label-custom">Title Override</label>
                                    <input type="text" name="title" id="ov_title" class="form-control-custom" placeholder="Auto-detected from file/H1" value="{{ old('title') }}">
                                </div>
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label-custom">URL Slug Override</label>
                                    <input type="text" name="slug" id="ov_slug" class="form-control-custom" placeholder="Auto-detected slug" value="{{ old('slug') }}">
                                </div>
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label-custom">Focus Keyword</label>
                                    <input type="text" name="focus_keyword" id="ov_focus_keyword" class="form-control-custom" placeholder="Auto-detected keyword" value="{{ old('focus_keyword') }}">
                                </div>
                                <div class="col-md-6 form-group mb-3">
                                    <label class="form-label-custom">Meta Title</label>
                                    <input type="text" name="meta_title" id="ov_meta_title" class="form-control-custom" placeholder="Auto-detected meta title" value="{{ old('meta_title') }}">
                                </div>
                                <div class="col-12 form-group mb-3">
                                    <label class="form-label-custom">Meta Description</label>
                                    <textarea name="meta_descriptions" id="ov_meta_desc" rows="2" class="form-control-custom" placeholder="Auto-detected meta description">{{ old('meta_descriptions') }}</textarea>
                                </div>
                                <div class="col-12 form-group mb-0">
                                    <label class="form-label-custom">Meta Keywords</label>
                                    <input type="text" name="meta_keywords" id="ov_meta_keywords" class="form-control-custom" placeholder="Auto-detected comma-separated keywords" value="{{ old('meta_keywords') }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT COLUMN: SETTINGS & IMAGES -->
                    <div class="col-lg-5 col-12">
                        <div class="card-box">
                            <h3 class="card-box-title"><i class="fa fa-cog text-primary"></i> Publishing Settings</h3>

                            <div class="form-group mb-3">
                                <label class="form-label-custom">Language</label>
                                <select name="lang" class="form-control-custom">
                                    @foreach($languages as $code => $langName)
                                    <option value="{{ $code }}" {{ $code === 'en' ? 'selected' : '' }}>{{ $langName }} ({{ $code }})</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label-custom">If URL Slug Already Exists</label>
                                <select name="duplicate_mode" class="form-control-custom">
                                    <option value="unique">Create new post with unique slug (-2, -3)</option>
                                    <option value="update">Update existing post content &amp; SEO</option>
                                    <option value="skip">Skip existing slug</option>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label-custom">Categories (Applied to Imported Posts)</label>
                                <div style="max-height: 150px; overflow-y: auto; border: 1.5px solid #E2E8F0; border-radius: 8px; padding: 10px 12px; background: #F8FAFC;">
                                    @foreach($categories as $cate)
                                    <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 500; color: #334155; margin-bottom: 6px; cursor: pointer;">
                                        <input type="checkbox" name="cate_id[]" value="{{ $cate->id }}">
                                        {!! $cate->heading !!}
                                    </label>
                                    @endforeach
                                </div>
                            </div>

                            <div class="form-group mb-0">
                                <label style="display: flex; align-items: center; gap: 8px; font-weight: 700; font-size: 13px; color: #475569; cursor: pointer;">
                                    <input type="checkbox" name="featured" value="1"> Mark as Featured Post
                                </label>
                            </div>
                        </div>

                        <div class="card-box">
                            <h3 class="card-box-title"><i class="fa fa-picture-o text-primary"></i> Images (Optional)</h3>

                            <div class="form-group mb-3">
                                <label class="form-label-custom">Featured Image (Single Post)</label>
                                <input type="file" name="image" class="form-control-custom" accept="image/*">
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label-custom">In-Article Infographic Image (Single Post)</label>
                                <input type="file" name="infographic_image" class="form-control-custom" accept="image/*">
                                <input type="text" name="infographic_alt" class="form-control-custom" style="margin-top: 8px;" placeholder="Infographic alt text (optional)">
                                <select name="infographic_placement" class="form-control-custom" style="margin-top: 8px;">
                                    <option value="after_intro">Place automatically after introduction</option>
                                    <option value="before_second_h2">Place before 2nd section heading</option>
                                    <option value="before_faq">Place before FAQ section</option>
                                    <option value="end">Place at end of article</option>
                                </select>
                            </div>

                            <div class="form-group mb-0">
                                <label class="form-label-custom">Bulk Image Files (Auto-matched for Multiple <code>.md</code> Files)</label>
                                <input type="file" name="asset_images[]" multiple accept="image/*" class="form-control-custom">
                                <div style="font-size: 11.5px; color: #64748B; margin-top: 4px;">
                                    Tip: Include keywords in filenames (e.g. <code>driver-nagpur-featured.webp</code>, <code>driver-nagpur-infographic.webp</code>) to auto-attach to each uploaded article.
                                </div>
                            </div>
                        </div>

                        <div class="card-box">
                            <h3 class="card-box-title"><i class="fa fa-user-circle text-primary"></i> Author Profile</h3>
                            <div class="form-group mb-2">
                                <label class="form-label-custom" style="font-size: 12px;">Author Name</label>
                                <input type="text" name="author_name" class="form-control-custom" value="{{ old('author_name', 'Abhishek Sharma') }}">
                            </div>
                            <div class="form-group mb-2">
                                <label class="form-label-custom" style="font-size: 12px;">Title / Designation</label>
                                <input type="text" name="author_title" class="form-control-custom" value="{{ old('author_title', 'Career Consultant & Lead Editor') }}">
                            </div>
                            <div class="form-group mb-0">
                                <label class="form-label-custom" style="font-size: 12px;">Author Bio</label>
                                <textarea name="author_bio" rows="2" class="form-control-custom">{{ old('author_bio', 'Passionate career counselor and recruitment specialist sharing expert job search strategies, interview preparation techniques, and hiring insights across India.') }}</textarea>
                            </div>
                        </div>

                        <div class="card-box" style="display: flex; gap: 10px; justify-content: flex-end; flex-wrap: wrap;">
                            <button type="submit" onclick="$('#smart_action_type').val('draft')" class="btn btn-default" style="border-radius: 8px; font-weight: 700; padding: 10px 18px;">
                                <i class="fa fa-save"></i> Import as Draft(s)
                            </button>
                            <button type="submit" onclick="$('#smart_action_type').val('publish')" class="btn btn-success" style="background: #03855c; border-color: #03855c; border-radius: 8px; font-weight: 700; padding: 10px 22px;">
                                <i class="fa fa-send"></i> Import &amp; Publish Now
                            </button>
                        </div>
                    </div>
                </div>
            </form>

        </div>
    </div>
</div>

@push('scripts')
<script>
(function() {
    var fileInput = document.getElementById('article_files');
    var dropZone = document.getElementById('articleDropZone');
    var listEl = document.getElementById('selectedFilesList');

    function renderSelectedFiles() {
        listEl.innerHTML = '';
        if (!fileInput.files || !fileInput.files.length) return;
        Array.from(fileInput.files).forEach(function(f) {
            var span = document.createElement('span');
            span.className = 'file-chip';
            span.textContent = f.name + ' (' + Math.max(1, Math.round(f.size / 1024)) + ' KB)';
            listEl.appendChild(span);
        });
    }

    fileInput.addEventListener('change', renderSelectedFiles);

    ['dragenter', 'dragover'].forEach(function(evt) {
        dropZone.addEventListener(evt, function(e) {
            e.preventDefault();
            dropZone.classList.add('drag-over');
        });
    });
    ['dragleave', 'drop'].forEach(function(evt) {
        dropZone.addEventListener(evt, function(e) {
            e.preventDefault();
            dropZone.classList.remove('drag-over');
        });
    });
    dropZone.addEventListener('drop', function(e) {
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
            fileInput.files = e.dataTransfer.files;
            renderSelectedFiles();
        }
    });

    $('#btnPreviewImport').on('click', function() {
        var $btn = $(this);
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Parsing...');

        var fd = new FormData(document.getElementById('formSmartImport'));
        $.ajax({
            url: '{{ route("admin.blog.smart_import.preview") }}',
            type: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            success: function(res) {
                $btn.prop('disabled', false).html('<i class="fa fa-eye text-primary"></i> Preview Extracted Fields');
                if (!res.success || !res.items || !res.items.length) return;

                if (res.items.length === 1) {
                    var it = res.items[0];
                    if (!$('#ov_title').val()) $('#ov_title').val(it.heading);
                    if (!$('#ov_slug').val()) $('#ov_slug').val(it.slug);
                    if (!$('#ov_focus_keyword').val()) $('#ov_focus_keyword').val(it.focus_keyword);
                    if (!$('#ov_meta_title').val()) $('#ov_meta_title').val(it.meta_title);
                    if (!$('#ov_meta_desc').val()) $('#ov_meta_desc').val(it.meta_descriptions);
                    if (!$('#ov_meta_keywords').val()) $('#ov_meta_keywords').val(it.meta_keywords);
                }

                var html = '';
                res.items.forEach(function(it) {
                    var badge = it.slug_exists
                        ? '<span style="background:#FEF3C7;color:#92400E;padding:2px 7px;border-radius:10px;font-size:11px;font-weight:700;">Slug exists</span>'
                        : '<span style="background:#DCFCE7;color:#166534;padding:2px 7px;border-radius:10px;font-size:11px;font-weight:700;">New slug</span>';
                    html += '<div style="background:#fff;border:1px solid #E2E8F0;border-radius:8px;padding:12px 14px;margin-bottom:10px;">';
                    html += '<div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;"><strong>' + $('<div>').text(it.heading).html() + '</strong> ' + badge + '</div>';
                    html += '<div style="font-size:12px;color:#475569;margin-top:4px;">Slug: <code>/blog/' + $('<div>').text(it.slug).html() + '</code> &bull; Words: <strong>' + it.word_count + '</strong> &bull; Format: <strong>' + it.format + '</strong></div>';
                    html += '<div style="font-size:12px;color:#64748B;margin-top:4px;">Meta: ' + $('<div>').text(it.meta_title).html() + '</div>';
                    html += '<div style="font-size:12px;color:#64748B;margin-top:4px;">' + $('<div>').text(it.content_preview).html() + '</div>';
                    html += '</div>';
                });

                $('#previewContent').html(html);
                $('#previewBox').slideDown(180);
            },
            error: function(xhr) {
                $btn.prop('disabled', false).html('<i class="fa fa-eye text-primary"></i> Preview Extracted Fields');
                var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Unable to parse content.';
                alert(msg);
            }
        });
    });
})();
</script>
@endpush
@endsection
