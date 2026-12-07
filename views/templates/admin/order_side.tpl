<div class="card mt-2">
  <div class="card-header"><h3 class="card-header-title">Buoni regalo</h3></div>
  <div class="card-body">
    {if $jpz_gc_cards}
      <ul class="list-unstyled mb-2">
        {foreach $jpz_gc_cards as $card}
          <li>
            <a href="{$jpz_gc_admin_url|escape:'html':'UTF-8'}&amp;jpz_gc_search={$card.code|escape:'url'}"><strong>{$card.code|escape:'html':'UTF-8'}</strong></a>
            {$card.amount|string_format:"%.2f"} €, saldo {$card.balance|string_format:"%.2f"} €
            {if $card.status == 'review'}<span class="badge badge-warning">da verificare</span>{elseif $card.status == 'cancelled'}<span class="badge badge-danger">annullato</span>{/if}
          </li>
        {/foreach}
      </ul>
    {elseif !$jpz_gc_redeemed}
      <p class="mb-2">{if $jpz_gc_paid}Ordine pagato ma buono non ancora emesso: controlla il registro (Parametri avanzati &gt; Log).{else}Il buono verrà creato e inviato quando l'ordine passa a uno stato pagato.{/if}</p>
    {/if}
    {if $jpz_gc_redeemed}
      <p class="mb-0">Pagato con buono regalo:
        {foreach $jpz_gc_redeemed as $usage}<strong>{$usage.code|escape:'html':'UTF-8'}</strong> {$usage.amount|string_format:"%.2f"} €{if !$usage@last}, {/if}{/foreach}.
        {if $jpz_gc_multipurpose}Buono multiuso: per il gestionale e la contabilità è un incasso, non uno sconto.{/if}
      </p>
    {/if}
  </div>
</div>
