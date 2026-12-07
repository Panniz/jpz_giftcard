<section class="jpz-gc-order-detail box mb-4">
  <h3 class="h5">{l s='Gift cards in this order' d='Modules.Jpzgiftcard.Shop'}</h3>
  {if $jpz_gc_cards}
    <ul class="mb-0">
      {foreach $jpz_gc_cards as $card}
        <li>
          <a href="{$card.url}" rel="nofollow">{$card.code}</a>:
          {l s='%amount%, remaining balance %balance%, valid until %date%' sprintf=['%amount%' => $card.amount, '%balance%' => $card.balance, '%date%' => $card.expire] d='Modules.Jpzgiftcard.Shop'}
        </li>
      {/foreach}
    </ul>
  {else}
    <p class="mb-0">{l s='You will receive the gift card by email, with a printable PDF, as soon as the payment is confirmed.' d='Modules.Jpzgiftcard.Shop'}</p>
  {/if}
</section>
