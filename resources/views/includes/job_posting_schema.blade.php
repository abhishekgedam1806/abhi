@php
    $schemaData = (new \App\Services\JobPostingSchemaService())->build($job);
@endphp

@if(!empty($schemaData))
<!-- Dynamic Google JobPosting JSON-LD -->
<script type="application/ld+json">
{!! json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) !!}
</script>
@endif
