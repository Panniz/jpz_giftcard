{extends file='page.tpl'}

{block name='page_title'}
  {l s='Your gift card' d='Modules.Jpzgiftcard.Shop'}
{/block}

{block name='page_content'}
  {if !$jpz_gc_card}
    <p>{l s='This gift card link is not valid or the gift card is no longer active.' d='Modules.Jpzgiftcard.Shop'}</p>
  {else}
    <div class="jpz-gc-card card mb-4">
      <div class="card-body text-center">
        <p class="text-uppercase text-muted mb-1">{l s='Gift card' d='Modules.Jpzgiftcard.Shop'}</p>
        <p class="display-6 fw-bold mb-3">{$jpz_gc_card.amount}</p>
        <p class="mb-1 text-muted small">{l s='Code' d='Modules.Jpzgiftcard.Shop'}</p>
        <p class="fs-4 font-monospace fw-bold mb-3" style="letter-spacing:.08em">{$jpz_gc_card.code}</p>
        <p class="mb-0">
          {l s='Remaining balance: %balance%' sprintf=['%balance%' => $jpz_gc_card.balance] d='Modules.Jpzgiftcard.Shop'}
          &middot;
          {if $jpz_gc_card.expired}
            {l s='Expired on %date%' sprintf=['%date%' => $jpz_gc_card.expire] d='Modules.Jpzgiftcard.Shop'}
          {else}
            {l s='Valid until %date%' sprintf=['%date%' => $jpz_gc_card.expire] d='Modules.Jpzgiftcard.Shop'}
          {/if}
        </p>
      </div>
    </div>

    <h2 class="h4">{l s='Personalise and print' d='Modules.Jpzgiftcard.Shop'}</h2>
    <p>{l s='Add the name of the person you are giving it to and a message: they will appear on the PDF. Everything is optional.' d='Modules.Jpzgiftcard.Shop'}</p>

    <form action="{$jpz_gc_form_url}" method="post" class="mb-4">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label" for="jpz-gc-recipient">{l s='For (recipient)' d='Modules.Jpzgiftcard.Shop'}</label>
          <input class="form-control" type="text" id="jpz-gc-recipient" name="recipient_name" maxlength="{$jpz_gc_max_name}" value="{$jpz_gc_card.recipient_name}" autocomplete="off">
        </div>
        <div class="col-md-6">
          <label class="form-label" for="jpz-gc-sender">{l s='From' d='Modules.Jpzgiftcard.Shop'}</label>
          <input class="form-control" type="text" id="jpz-gc-sender" name="sender_name" maxlength="{$jpz_gc_max_name}" value="{$jpz_gc_card.sender_name}" autocomplete="off">
        </div>
        <div class="col-12">
          <label class="form-label" for="jpz-gc-message">{l s='Message' d='Modules.Jpzgiftcard.Shop'}</label>
          <textarea class="form-control" id="jpz-gc-message" name="message" rows="3" maxlength="{$jpz_gc_max_message}">{$jpz_gc_card.message}</textarea>
          <div class="form-text">{l s='Up to %max% characters.' sprintf=['%max%' => $jpz_gc_max_message] d='Modules.Jpzgiftcard.Shop'}</div>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" name="submitGiftCardPersonalize" value="1" class="btn btn-outline-primary">{l s='Save' d='Modules.Jpzgiftcard.Shop'}</button>
        <a class="btn btn-primary" href="{$jpz_gc_pdf_url}" rel="nofollow">{l s='Download PDF' d='Modules.Jpzgiftcard.Shop'}</a>
      </div>
    </form>

    <h2 class="h4">{l s='How to use it' d='Modules.Jpzgiftcard.Shop'}</h2>
    <ul>
      <li>{l s='Enter the code in the cart, in the "promo code" field.' d='Modules.Jpzgiftcard.Shop'}</li>
      <li>{l s='It can be used in more than one order until the balance runs out.' d='Modules.Jpzgiftcard.Shop'}</li>
      <li>{l s='For now it can only be used on this website, not in our stores. It is not redeemable for cash.' d='Modules.Jpzgiftcard.Shop'}</li>
    </ul>
  {/if}
{/block}
