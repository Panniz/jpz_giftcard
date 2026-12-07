{* Back office del modulo jpz_giftcard. Smarty del BO non applica l'escape automatico: ogni valore passa da |escape. *}
{assign var=statusLabels value=['active' => 'Attivo', 'review' => 'Da verificare', 'cancelled' => 'Annullato']}

{if $jpz_gc_detail}
  {assign var=card value=$jpz_gc_detail.card}
  <div class="panel">
    <div class="panel-heading"><i class="icon-gift"></i> Buono {$card->code|escape:'html':'UTF-8'}</div>
    <div class="row">
      <div class="col-md-6">
        <dl class="dl-horizontal">
          <dt>Valore</dt><dd>{$card->amount|string_format:"%.2f"} €</dd>
          <dt>Saldo residuo</dt><dd><strong>{$jpz_gc_detail.balance|string_format:"%.2f"} €</strong></dd>
          <dt>Stato</dt><dd>{$statusLabels[$card->status]|default:$card->status|escape:'html':'UTF-8'}</dd>
          <dt>Emesso il</dt><dd>{$card->date_add|escape:'html':'UTF-8'}</dd>
          <dt>Scade il</dt><dd>{$card->date_expire|escape:'html':'UTF-8'}</dd>
          <dt>Email inviata</dt><dd>{if $card->date_sent}{$card->date_sent|escape:'html':'UTF-8'}{else}no{/if}</dd>
          <dt>Ordine</dt><dd>{$jpz_gc_detail.order->reference|escape:'html':'UTF-8'} (#{$card->id_order|intval})</dd>
          <dt>Cliente</dt><dd>{$jpz_gc_detail.customer->firstname|escape:'html':'UTF-8'} {$jpz_gc_detail.customer->lastname|escape:'html':'UTF-8'} &lt;{$jpz_gc_detail.customer->email|escape:'html':'UTF-8'}&gt;</dd>
          <dt>Per / Da</dt><dd>{$card->recipient_name|default:'-'|escape:'html':'UTF-8'} / {$card->sender_name|default:'-'|escape:'html':'UTF-8'}</dd>
          <dt>Messaggio</dt><dd>{$card->message|default:'-'|escape:'html':'UTF-8'}</dd>
        </dl>
      </div>
      <div class="col-md-6">
        <h4>Utilizzi</h4>
        {if $jpz_gc_detail.usages}
          <table class="table">
            <thead><tr><th>Data</th><th>Ordine</th><th class="text-right">Importo</th></tr></thead>
            <tbody>
              {foreach $jpz_gc_detail.usages as $usage}
                <tr><td>{$usage.date_add|escape:'html':'UTF-8'}</td><td>{$usage.reference|escape:'html':'UTF-8'} (#{$usage.id_order|intval})</td><td class="text-right">{$usage.amount|string_format:"%.2f"} €</td></tr>
              {/foreach}
            </tbody>
          </table>
        {else}
          <p>Mai usato.</p>
        {/if}
        <h4>Regole carrello (codice e residui)</h4>
        <table class="table">
          <thead><tr><th>Codice</th><th class="text-right">Valore</th><th>Disponibile</th><th>Attiva</th></tr></thead>
          <tbody>
            {foreach $jpz_gc_detail.chain as $rule}
              <tr><td>{$rule.code|escape:'html':'UTF-8'}</td><td class="text-right">{$rule.reduction_amount|string_format:"%.2f"} €</td><td>{if $rule.quantity > 0}sì{else}usata{/if}</td><td>{if $rule.active}sì{else}no{/if}</td></tr>
            {/foreach}
          </tbody>
        </table>
      </div>
    </div>
    <div class="panel-footer">
      <a class="btn btn-default" href="{$jpz_gc_url|escape:'html':'UTF-8'}"><i class="process-icon-back"></i> Elenco</a>
      <a class="btn btn-default" href="{$jpz_gc_url|escape:'html':'UTF-8'}&amp;jpz_gc_pdf={$card->id|intval}"><i class="process-icon-download"></i> PDF</a>
      <form method="post" action="{$jpz_gc_url|escape:'html':'UTF-8'}&amp;jpz_gc_id={$card->id|intval}" style="display:inline">
        <input type="hidden" name="jpz_gc_id" value="{$card->id|intval}">
        {if $card->status == 'review'}
          <button class="btn btn-primary" name="submitJpzGcApprove" value="1" onclick="return confirm('Sbloccare il buono e inviarlo al cliente? Controlla prima che l\'ordine sia stato pagato per intero.');"><i class="process-icon-ok"></i> Sblocca e invia</button>
        {/if}
        {if $card->status == 'active'}
          <button class="btn btn-default" name="submitJpzGcResend" value="1"><i class="process-icon-envelope"></i> Rinvia email</button>
        {/if}
        {if $card->status != 'cancelled'}
          <button class="btn btn-default" name="submitJpzGcCancel" value="1" onclick="return confirm('Annullare il buono? Il codice smette di funzionare.');"><i class="process-icon-cancel"></i> Annulla buono</button>
        {/if}
      </form>
    </div>
  </div>
{/if}

<div class="panel">
  <div class="panel-heading"><i class="icon-gift"></i> Buoni emessi</div>
  <p>
    Buoni attivi: <strong>{$jpz_gc_totals.count|intval}</strong>,
    valore emesso <strong>{$jpz_gc_totals.issued|string_format:"%.2f"} €</strong>,
    già speso <strong>{$jpz_gc_totals.redeemed|string_format:"%.2f"} €</strong>.
  </p>
  <form method="post" action="{$jpz_gc_url|escape:'html':'UTF-8'}" class="form-inline" style="margin-bottom:12px">
    <input type="text" name="jpz_gc_search" class="form-control" style="width:320px" placeholder="Codice, ordine, email, cognome o destinatario" value="{$jpz_gc_search|escape:'html':'UTF-8'}">
    <button class="btn btn-default" type="submit"><i class="icon-search"></i> Cerca</button>
  </form>
  {if $jpz_gc_rows}
    <table class="table">
      <thead>
        <tr><th>Codice</th><th>Emesso</th><th>Ordine</th><th>Cliente</th><th>Per</th><th class="text-right">Valore</th><th class="text-right">Saldo</th><th>Scadenza</th><th>Stato</th></tr>
      </thead>
      <tbody>
        {foreach $jpz_gc_rows as $row}
          <tr>
            <td><a href="{$jpz_gc_url|escape:'html':'UTF-8'}&amp;jpz_gc_id={$row.id_giftcard|intval}"><strong>{$row.code|escape:'html':'UTF-8'}</strong></a></td>
            <td>{$row.date_add|date_format:'%d/%m/%Y'}</td>
            <td>{$row.reference|escape:'html':'UTF-8'}</td>
            <td>{$row.firstname|escape:'html':'UTF-8'} {$row.lastname|escape:'html':'UTF-8'}</td>
            <td>{$row.recipient_name|escape:'html':'UTF-8'}</td>
            <td class="text-right">{$row.amount|string_format:"%.2f"} €</td>
            <td class="text-right">{$row.balance|string_format:"%.2f"} €</td>
            <td>{$row.date_expire|date_format:'%d/%m/%Y'}{if $row.expired} <span class="badge">scaduto</span>{/if}</td>
            <td>
              {if $row.status == 'review'}<span class="badge badge-warning">Da verificare</span>
              {elseif $row.status == 'cancelled'}<span class="badge badge-danger">Annullato</span>
              {else}<span class="badge badge-success">Attivo</span>{/if}
              {if $row.status == 'active' && !$row.date_sent} <span class="badge badge-danger">email non inviata</span>{/if}
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {else}
    <p>Nessun buono{if $jpz_gc_search} per questa ricerca{/if}.</p>
  {/if}
</div>

<div class="panel">
  <div class="panel-heading"><i class="icon-cogs"></i> Prodotti buono regalo</div>
  {if $jpz_gc_products}
    <table class="table">
      <thead><tr><th>ID</th><th>Prodotto</th><th class="text-right">Valore buono</th><th class="text-right">Prezzo al cliente</th><th>Sul sito</th></tr></thead>
      <tbody>
        {foreach $jpz_gc_products as $product}
          <tr>
            <td>{$product.id|intval}</td>
            <td><a href="{$product.edit_url|escape:'html':'UTF-8'}">{$product.name|escape:'html':'UTF-8'}</a></td>
            <td class="text-right">{$product.amount|string_format:"%.2f"} €</td>
            <td class="text-right">{$product.price|string_format:"%.2f"} €{if abs($product.price - $product.amount) > 0.01} <span class="badge badge-danger">diverso dal valore: i buoni resteranno da verificare</span>{/if}</td>
            <td>{if $product.active}sì{else}no{/if}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    <form method="post" action="{$jpz_gc_url|escape:'html':'UTF-8'}">
      <button class="btn btn-primary" name="submitJpzGcPublish" value="1" onclick="return confirm('Pubblicare i buoni regalo sul sito?');">Pubblica sul sito</button>
      <button class="btn btn-default" name="submitJpzGcUnpublish" value="1">Togli dal sito</button>
    </form>
    <p class="help-block">Il prezzo e la regola IVA dei prodotti li gestisce il modulo: non modificarli dalla scheda prodotto. Per un taglio in più scrivi solo quell'importo qui sotto.</p>
  {else}
    <p>I prodotti non ci sono ancora. Il modulo crea la categoria "Buoni regalo" e un prodotto virtuale per ogni taglio, <strong>disattivati</strong>: li controlli e poi li pubblichi.</p>
  {/if}
  <form method="post" action="{$jpz_gc_url|escape:'html':'UTF-8'}" class="form-inline">
    <label for="jpz-gc-amounts">Tagli in euro, separati da virgola</label>
    <input type="text" id="jpz-gc-amounts" name="jpz_gc_amounts" class="form-control" value="{if !$jpz_gc_products}{$jpz_gc_default_amounts|escape:'html':'UTF-8'}{/if}">
    <button class="btn btn-default" name="submitJpzGcCreateProducts" value="1">Crea prodotti</button>
  </form>
</div>

<div class="panel">
  <div class="panel-heading"><i class="icon-cogs"></i> Impostazioni</div>
  <form method="post" action="{$jpz_gc_url|escape:'html':'UTF-8'}" class="form-horizontal">
    <div class="form-group">
      <label class="control-label col-lg-3" for="jpz-gc-months">Validità (mesi)</label>
      <div class="col-lg-2"><input type="number" min="1" max="60" id="jpz-gc-months" name="jpz_gc_months" class="form-control" value="{$jpz_gc_months|intval}"></div>
      <div class="col-lg-7"><p class="help-block">Vale per i buoni emessi da ora in poi.</p></div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-3" for="jpz-gc-tax">IVA alla vendita del buono</label>
      <div class="col-lg-4">
        <select id="jpz-gc-tax" name="jpz_gc_tax_group" class="form-control">
          <option value="0"{if $jpz_gc_tax_group == 0} selected{/if}>Nessuna: buono multiuso (IVA quando viene speso)</option>
          {foreach $jpz_gc_tax_groups as $group}
            <option value="{$group.id_tax_rules_group|intval}"{if $jpz_gc_tax_group == $group.id_tax_rules_group} selected{/if}>{$group.name|escape:'html':'UTF-8'}: buono monouso (IVA alla vendita)</option>
          {/foreach}
        </select>
      </div>
      <div class="col-lg-5"><p class="help-block">La sceglie il commercialista. Il valore del buono resta sempre quello pieno, IVA inclusa; cambiando la scelta si aggiorna il prezzo senza IVA dei prodotti.</p></div>
    </div>
    <div class="panel-footer">
      <button type="submit" class="btn btn-default pull-right" name="submitJpzGcSettings" value="1"><i class="process-icon-save"></i> Salva</button>
    </div>
  </form>
</div>
