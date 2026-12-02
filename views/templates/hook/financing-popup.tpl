<div id="jet-product-popup-container" class="modalpayment_jet creditjet-product-popup-scope" role="dialog" aria-modal="true" aria-label="Купи на изплащане">
    <div class="modalpayment-content_jet">
        <div class="jet_offer_loader" aria-hidden="true"></div>
        <div id="jet_body">
            <div class="jet_PopUp_Detailed_v1">
                <div class="jet_Mask">

                    <div id="jet_step_1">
                        <p id="jet_financial_message" class="jet_financial_message" role="status" hidden></p>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_parva">Първоначална вноска ({$jet_sign})</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active" type="number" min="0" step="0.01" id="jet_parva" value="0" />
                                <button type="button" id="btn_preizcisli"
                                    class="jet_button_preizcisli">Преизчисли</button>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                    Цена на стоките ({$jet_sign})
                            </div>
                            <div class="jet_column_right">
                                    <div class="jet_input_text jet_disable">
                                        <div><span id="jet_priceall"></span></div>
                                        <div></div>
                                    </div>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_vnoski">Брой погасителни вноски</label>
                            </div>
                            <div class="jet_column_right">
                                <select id="jet_vnoski" class="jet_input_text">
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
                                    <div class="jet_input_text jet_disable">
                                        <div><span id="jet_total_credit_price"></span></div>
                                        <div></div>
                                    </div>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                    Месечна вноска ({$jet_sign})
                            </div>
                            <div class="jet_column_right">
                                    <div class="jet_input_text jet_disable">
                                        <div><span id="jet_vnoska_popup"></span></div>
                                        <div></div>
                                    </div>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                Фикс ГПР (%)
                            </div>
                            <div class="jet_column_right">
                                <div class="jet_input_text jet_disable">
                                    <div><span id="jet_gpr"></span></div>
                                    <div></div>
                                </div>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                ГЛП (%)
                            </div>
                            <div class="jet_column_right">
                                <div class="jet_input_text jet_disable">
                                    <div><span id="jet_glp"></span></div>
                                    <div></div>
                                </div>
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                    Общо плащания ({$jet_sign})
                            </div>
                            <div class="jet_column_right">
                                    <div class="jet_input_text jet_disable">
                                        <div><span id="jet_obshto"></span></div>
                                        <div></div>
                                    </div>
                            </div>
                        </div>
                        <div class="jet_hr"></div>
                        <div class="jet_row_footer">
                            <div style="padding-bottom: 5px;">
                                <input type="checkbox" name="uslovia" value="uslovia" id="uslovia" aria-labelledby="uslovia_label" required
                                    class="jet_uslovia" />
                                &nbsp;&nbsp;&nbsp;
                                <a href="https://www.postbank.bg/common-conditions-PFBG" class="jet_uslovia_a"
                                    title="Условия за кандидатстване на ПБ Лични Финанси" target="_blank" rel="noopener">
                                    <span id="uslovia_label" style="font-size: 14px;">Запознах се с условията за кандидатстване на ПБ Лични финанси</span>
                                </a>
                            </div>
                            <div>
                                <input type="checkbox" name="uslovia1" value="uslovia1" id="uslovia1" aria-labelledby="uslovia1_label" required
                                    class="jet_uslovia" />
                                &nbsp;&nbsp;&nbsp;
                                <a href="https://www.postbank.bg/Personal-Data-PFBG-retailers" class="jet_uslovia_a"
                                    title="Регламент (ЕС) 2016/679 от 27 април 2016 г. за защита на физическите лица по отношение на обработката на лични данни и за свободното движение на такива данни и за отмяна на Директива 95/46 / ЕО"
                                    target="_blank" rel="noopener">
                                    <span id="uslovia1_label" style="font-size: 14px;">"GDPR" означава Регламент (ЕС) 2016/679 от 27 април 2016 г. за защита на физическите лица по отношение на обработката на лични данни и за свободното движение на такива данни и за отмяна на Директива 95/46 / ЕО</span>
                                </a>
                            </div>
                        </div>
                        <div class="jet_row_bottom">
                            <button type="button" class="jet_btn" id="back_jetcredit">Откажи</button>
                            {if !$isCart}
                                <button type="button" class="jet_btn" id="buy_cart_jetcredit">Добави в количката</button>
                            {/if}
                            <button type="button" class="jet_btn" id="buy_jetcredit" style="opacity: 0.5;" disabled>Купи на изплащане</button>
                        </div>
                    </div>

                    <div id="jet_step_2" style="display: none;">
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_name">Име *</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active jet_left" type="text" id="jet_name" required
                                    autocomplete="off" value="{$jet_name}" />
                                <input type="hidden" id="jet_lname" autocomplete="off" value="" />
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_lastname">Фамилия *</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active jet_left" type="text" id="jet_lastname" required
                                    autocomplete="off" value="{$jet_lastname}" />
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_egn">ЕГН *</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active jet_left" type="text" id="jet_egn" required maxlength="10" inputmode="numeric"
                                    autocomplete="off" value="" />
                            </div>
                        </div>
                        {if !$jet_owned_address}
                            <div class="jet_row jet_row_address">
                                <div class="jet_column_left">
                                    <label for="jet_address">Адрес *</label>
                                </div>
                                <div class="jet_column_right">
                                    <input class="jet_input_text_active jet_left" type="text" id="jet_address"
                                        name="jet_address" autocomplete="street-address" maxlength="128" required
                                        aria-describedby="jet_address_error"
                                        data-invalid-message="{$jet_address_invalid_message|escape:'html':'UTF-8'}" />
                                    <span id="jet_address_error" role="alert"></span>
                                </div>
                            </div>
                        {/if}
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_phone">Моб. телефон *</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active jet_left" type="text" id="jet_phone" required inputmode="tel"
                                    autocomplete="off" value="{$jet_phone}" />
                            </div>
                        </div>
                        <div class="jet_row">
                            <div class="jet_column_left">
                                <label for="jet_email">E-Mail *</label>
                            </div>
                            <div class="jet_column_right">
                                <input class="jet_input_text_active jet_left" type="text" id="jet_email" required inputmode="email"
                                    autocomplete="off" value="{$jet_email}" />
                            </div>
                        </div>
                        <div class="jet_hr"></div>
                        <div class="jet_row_footer">
                            <div style="padding-bottom: 5px;">
                                <input type="checkbox" name="uslovia2" value="uslovia2" id="uslovia2" aria-labelledby="uslovia2_label" required
                                    class="jet_uslovia" />
                                &nbsp;&nbsp;&nbsp;
                                <a href="https://www.postbank.bg/common-conditions-PFBG" class="jet_uslovia_a"
                                    title="Условия за кандидатстване на ПБ Лични Финанси" target="_blank" rel="noopener">
                                    <span id="uslovia2_label" style="font-size: 14px;">Запознах се с условията за кандидатстване на ПБ Лични финанси</span>
                                </a>
                            </div>
                            <div style="padding-bottom: 5px;">
                                <a href="https://www.postbank.bg/product-information-PBPG-retailers"
                                    class="jet_uslovia_a" title="Продуктова Информация на ПБ Лични финанси"
                                    target="_blank" rel="noopener">
                                    <span style="font-size: 14px;">Продуктова Информация на ПБ Лични финанси</span>
                                </a>
                            </div>
                        </div>
                        <div class="jet_row_bottom">
                            <button type="button" class="jet_btn" id="back2_jetcredit">Назад</button>
                            <div style="flex: 1;"></div>
                            <button type="button" class="jet_btn" id="close_jetcredit">Откажи</button>
                            <button type="button" class="jet_btn" id="buy2_jetcredit" style="opacity: 0.5;"
                                disabled>Изпрати</button>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>
