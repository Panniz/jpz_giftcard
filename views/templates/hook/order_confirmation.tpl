<section class="jpz-gc-confirmation card mb-4">
  <div class="card-body">
    <h3 class="h5">{l s='Your gift card' d='Modules.Jpzgiftcard.Shop'}</h3>
    {if $jpz_gc_cards}
      <p>{l s='We have emailed you the gift card. You can also personalise and download it here:' d='Modules.Jpzgiftcard.Shop'}</p>
      <ul class="mb-0">
        {foreach $jpz_gc_cards as $card}
          <li><a href="{$card.url}" rel="nofollow">{$card.amount} &middot; {$card.code}</a></li>
        {/foreach}
      </ul>
    {else}
      <p class="mb-0">{l s='You will receive the gift card by email, with a printable PDF, as soon as the payment is confirmed.' d='Modules.Jpzgiftcard.Shop'}</p>
    {/if}
  </div>
</section>
