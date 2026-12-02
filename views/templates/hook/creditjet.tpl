<div id="jet-product-button-container" class="creditjet-product-button-scope" style="padding-top:{$jet_gap}px;">
    <input type="hidden" id="jet_product_id" value="{$jet_id_product}" />
    <input type="hidden" id="jet_card_in" value="{$jet_card_in}" />
    <input type="hidden" id="jet_static_token" value="{$static_token|escape:'html':'UTF-8'}" />
    <input type="hidden" id="jet_submit_token" value="{$jet_submit_token|escape:'html':'UTF-8'}" />

    <div id="jet_alert_overlay" class="jet_alert_overlay" role="status"></div>
    {if $zaiavka1jet_text != ''}
        <table class="jet_table">
            <tr>
                <td class="jet_button_table">
                    <div class="jet_button_div_txt">
                        {$zaiavka1jet_text|escape:'html':'UTF-8'}
                    </div>
                </td>
            </tr>
        </table>
    {/if}
    {if $jet_button_design.jet_button_type == 'wide'}
        {include file='module:creditjet/views/templates/hook/wide-buttons.tpl' isCart=false}
    {else}
        <table class="jet_table_img">
            <tr>
                <td class="jet_button_table">
                    <button type="button" id="btn_jet" class="jet_standard_button" aria-haspopup="dialog">
                        <img class="jet_logo" src="{$modules_dir}creditjet/views/templates/img/jet.png"
                            alt="Кредитен модул ПБ Лични Финанси" title="Кредитен модул ПБ Лични Финанси" />
                    </button>
                </td>
            </tr>
            {if $is_vnoska == 1}
                <tr class="jet_button_installment">
                    <td class="jet_button_table">
                        <p><span id="jet_vnoski_text"></span> x <span id="jet_vnoska"></span> {$jet_sign}</p>
                    </td>
                </tr>
            {/if}
        </table>
        {if $jet_card_in == 1}
            <table class="jet_table_img">
                <tr>
                    <td class="jet_button_table">
                        <button type="button" id="btn_jet_card" class="jet_standard_button" aria-haspopup="dialog">
                            <img class="jet_logo" src="{$modules_dir}creditjet/views/templates/img/jet_card.png"
                                alt="Специални предложения само за клиенти, които вече имат кредитна карта, издадена от ПБ Лични Финанси."
                                title="Специални предложения само за клиенти, които вече имат кредитна карта, издадена от ПБ Лични Финанси." />
                        </button>
                    </td>
                </tr>
                {if $is_vnoska == 1}
                    <tr class="jet_button_installment">
                        <td class="jet_button_table">
                            <p><span id="jet_vnoski_text_card"></span> x <span id="jet_vnoska_card"></span> {$jet_sign}</p>
                        </td>
                    </tr>
                {/if}
            </table>
        {/if}
    {/if}
</div>

{include file='module:creditjet/views/templates/hook/financing-popup.tpl' isCart=false}
