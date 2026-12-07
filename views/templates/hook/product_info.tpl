<div class="jpz-gc-product-info mt-3">
  {if $jpz_gc_amounts|count > 1}
    <p class="mb-2 fw-semibold">{l s='Choose the amount' d='Modules.Jpzgiftcard.Shop'}</p>
    <div class="d-flex flex-wrap gap-2 mb-3" role="list">
      {foreach $jpz_gc_amounts as $option}
        {if $option.current}
          <span class="btn btn-primary disabled" role="listitem" aria-current="true">{$option.amount}</span>
        {else}
          <a class="btn btn-outline-primary" role="listitem" href="{$option.url}">{$option.amount}</a>
        {/if}
      {/foreach}
    </div>
  {/if}
  <ul class="small mb-0 ps-3">
    <li>{l s='Delivered by email with a printable PDF as soon as the payment is confirmed.' d='Modules.Jpzgiftcard.Shop'}</li>
    <li>{l s='Valid for %months% months, usable in more than one order.' sprintf=['%months%' => $jpz_gc_months] d='Modules.Jpzgiftcard.Shop'}</li>
    <li>{l s='Online only for now, not in our stores.' d='Modules.Jpzgiftcard.Shop'}</li>
    <li>{l s='Gift cards are bought in a separate order, without other products.' d='Modules.Jpzgiftcard.Shop'}</li>
  </ul>
</div>
