<div class="jet_wide_button_wrap" style="{$jet_button_design.style|escape:'html':'UTF-8'}">
    {foreach ['jet', 'jet_card'] as $channel}
        {if $channel == 'jet' || $jet_card_in == 1}
            {if $channel == 'jet_card'}
                {assign var='suffix' value='_card'}
                {assign var='label' value=$jet_button_design.jet_btn_text_card}
                {assign var='previewQuote' value=$jet_card|default:null}
            {else}
                {assign var='suffix' value=''}
                {assign var='label' value=$jet_button_design.jet_btn_text}
                {assign var='previewQuote' value=$jet_regular|default:null}
            {/if}
            <button type="button" class="jet_wide_button" id="btn_jet{$suffix}"
                {if $label == ''}aria-label="{if $channel == 'jet_card'}На вноски с твоята кредитна карта{else}Купи на изплащане с ПБ Лични Финанси{/if}"{/if}
                {if $isCart}
                    data-jet-cart-channel="{$channel}"
                    {if $previewQuote}data-jet-term="{$previewQuote.jet_vnoski}"{else}hidden style="display:none"{/if}
                {/if}>
                <span class="jet_wide_button_head">
                    <span class="jet_wide_button_label">{$label|escape:'html':'UTF-8'}</span>
                    {if $jet_button_design.jet_btn_logo == '1'}
                        <img class="jet_wide_button_logo" src="{$modules_dir|escape:'html':'UTF-8'}creditjet/views/templates/img/jet_logo.png" alt="ПБ Лични Финанси">
                    {/if}
                </span>
                {if $is_vnoska == 1}
                    <span class="jet_wide_button_text">
                        <span id="jet_vnoski_text{$suffix}">{if $isCart && $previewQuote}{$previewQuote.jet_vnoski}{/if}</span> x <span
                            class="jet_wide_installment_amount" id="jet_vnoska{$suffix}">{if $isCart && $previewQuote}{$previewQuote.jet_vnoska}{/if}</span> {$jet_sign}
                    </span>
                {/if}
            </button>
        {/if}
    {/foreach}
</div>
