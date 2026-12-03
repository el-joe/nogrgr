{{-- My ads (345:12744): grid of the product's ads (store's without a product) with status chips — Ready, Rendering %, Failed · refunded; empty state. --}}
<div class="ads-view" data-ads-view="history" hidden>
    <ul class="ads-history" data-ads-history></ul>
    <div hidden data-ads-history-empty>
        <x-ui::empty-state icon="ad-video" :title="__('ai::ad_studio.studio.history.empty_title')" :description="__('ai::ad_studio.studio.history.empty_body')" />
    </div>
</div>
