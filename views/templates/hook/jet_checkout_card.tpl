<form action="{$jet_action|escape:'html':'UTF-8'}" method="post" data-jet-checkout="jet_card_" data-jet-cart="{$jet_checkout_cart_id}">
    <input type="hidden" id="jet_static_token_card" value="{$static_token}" />
    <input type="hidden" name="jet_token" value="{$jet_checkout_submit_token|escape:'html':'UTF-8'}" />
    <input type="hidden" name="jet_card" value="1" />
    <input type="hidden" id="jet_card_offer" name="jet_card_offer" value="" />
    <input type="hidden" id="jet_card_submission_id" name="jet_card_submission_id" value="" />
    <input type="hidden" id="jet_card_source" name="jet_card_source" value="" />

    <div id="jet_card_alert_overlay" class="jet_alert_overlay"></div>
    <p id="jet_card_financial_message" class="jet_financial_message" role="status" hidden></p>
    <p class="jet_checkout_description">Моля, изберете подходящите за Вас условия:</p>
    <div class="jet_panel">
        <div class="jet_row jet_row_parva">
            <div class="jet_column_left">
                <label for="jet_card_parva">Първоначална вноска ({$jet_sign})</label>
            </div>
            <div class="jet_column_right">
                <input class="jet_input_text_active" type="number" min="0" step="0.01" id="jet_card_parva"
                    name="jet_card_parva_input" value="0" />
                <button type="button" id="jet_card_btn_preizcisli" class="jet_button_preizcisli">Преизчисли</button>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                    Цена на стоките ({$jet_sign})
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_priceall_input" name="jet_card_priceall_input" />
                    <div class="jet_input_text jet_disable">
                        <div><span id="jet_card_priceall"></span></div>
                        <div></div>
                    </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                <label for="jet_card_vnoski">Брой погасителни вноски</label>
            </div>
            <div class="jet_column_right">
                <select id="jet_card_vnoski" name="jet_card_vnoski_input" class="jet_input_text">
                    <option value="3" {if $jet_vnoski == 3}selected{/if}>3 месеца</option>
                    <option value="6" {if $jet_vnoski == 6}selected{/if}>6 месеца</option>
                    <option value="9" {if $jet_vnoski == 9}selected{/if}>9 месеца</option>
                    <option value="10" {if $jet_vnoski == 10}selected{/if}>10 месеца</option>
                    <option value="12" {if $jet_vnoski == 12}selected{/if}>12 месеца</option>
                    <option value="15" {if $jet_vnoski == 15}selected{/if}>15 месеца</option>
                    <option value="18" {if $jet_vnoski == 18}selected{/if}>18 месеца</option>
                    <option value="24" {if $jet_vnoski == 24}selected{/if}>24 месеца</option>
                    <option value="30" {if $jet_vnoski == 30}selected{/if}>30 месеца</option>
                    <option value="36" {if $jet_vnoski == 36}selected{/if}>36 месеца</option>
                </select>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                    Общо кредит ({$jet_sign})
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_total_credit_price_input" name="jet_card_total_credit_price_input" />
                    <div class="jet_input_text jet_disable">
                        <div><span id="jet_card_total_credit_price"></span></div>
                        <div></div>
                    </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                    Месечна вноска ({$jet_sign})
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_vnoska_input" name="jet_card_vnoska_input" />
                    <div class="jet_input_text jet_disable">
                        <div><span id="jet_card_vnoska"></span></div>
                        <div></div>
                    </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                Фикс ГПР (%)
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_gpr_input" name="jet_card_gpr_input" />
                <div class="jet_input_text jet_disable">
                    <div><span id="jet_card_gpr"></span></div>
                    <div></div>
                </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                ГЛП (%)
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_glp_input" name="jet_card_glp_input" />
                <div class="jet_input_text jet_disable">
                    <div><span id="jet_card_glp"></span></div>
                    <div></div>
                </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                    Общо плащания ({$jet_sign})
            </div>
            <div class="jet_column_right">
                <input type="hidden" id="jet_card_obshto_input" name="jet_card_obshto_input" />
                    <div class="jet_input_text jet_disable">
                        <div><span id="jet_card_obshto"></span></div>
                        <div></div>
                    </div>
            </div>
        </div>
        <div class="jet_row">
            <div class="jet_column_left">
                <label for="jet_card_egn">ЕГН *</label>
            </div>
            <div class="jet_column_right">
                <input class="jet_input_text_active jet_left" type="text" id="jet_card_egn" name="jet_card_egn"
                    required pattern="[0-9]{ldelim}10{rdelim}" maxlength="10" autocomplete="off" inputmode="numeric" />
            </div>
        </div>
        <div class="jet_hr"></div>
        <div class="jet_row_footer">
            <div style="padding-bottom: 5px;">
                <input type="checkbox" name="jet_card_uslovia" value="1" id="jet_card_uslovia" aria-labelledby="jet_card_uslovia_label" class="jet_uslovia" required />
                &nbsp;&nbsp;&nbsp;
                <a href="https://www.postbank.bg/common-conditions-PFBG" class="jet_uslovia_a"
                    title="Условия за кандидатстване на ПБ Лични Финанси" target="_blank" rel="noopener">
                    <span id="jet_card_uslovia_label" style="font-size: 12px;">Запознах се с условията за кандидатстване на ПБ Лични финанси</span>
                </a>
            </div>
            <div>
                <input type="checkbox" name="jet_card_uslovia1" value="1" id="jet_card_uslovia1" aria-labelledby="jet_card_uslovia1_label" class="jet_uslovia" required />
                &nbsp;&nbsp;&nbsp;
                <a href="https://www.postbank.bg/Personal-Data-PFBG-retailers" class="jet_uslovia_a"
                    title="Регламент (ЕС) 2016/679 от 27 април 2016 г. за защита на физическите лица по отношение на обработката на лични данни и за свободното движение на такива данни и за отмяна на Директива 95/46 / ЕО"
                    target="_blank" rel="noopener">
                    <span id="jet_card_uslovia1_label" style="font-size: 12px;">"GDPR" означава Регламент (ЕС) 2016/679 от 27 април 2016 г. за защита на физическите лица по отношение на обработката на лични данни и за свободното движение на такива данни и за отмяна на Директива 95/46 / ЕО</span>
                </a>
            </div>
        </div>
        <p id="jet_card_loader_message" class="jet_financial_message" role="status" hidden></p>
    </div>
</form>
