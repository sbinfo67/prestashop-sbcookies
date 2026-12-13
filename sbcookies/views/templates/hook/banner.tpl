{**
 * sbcookies : bandeau de consentement (première couche) et panneau de préférences (deuxième couche).
 * Licence AFL-3.0. Rendu par le hook displayBeforeBodyClosingTag ; le JS décide de l'affichage (le bloc est « hidden »).
 *
 * Variables : $sbc.text (HTML de confiance), $sbc.policy_url, $sbc.layout (modal|bar), $sbc.overlay, $sbc.overlay_opacity,
 * $sbc.colors (bg, text, accept_bg, accept_text, reject_bg, reject_text, custom_bg, custom_text, custom_border),
 * $sbc.custom_css, $sbc.finalities[] {id, name, description (HTML de confiance), technical, cookies[] {name, provider, provider_url, purpose, expiry}}.
 *}
{assign var='sbc_layout' value='modal'}
{if isset($sbc.layout) && $sbc.layout == 'bar'}{assign var='sbc_layout' value='bar'}{/if}
<div id="sbcookies-root" class="sbc-root sbc-layout-{$sbc_layout|escape:'htmlall':'UTF-8'}{if empty($sbc.overlay)} sbc-no-overlay{/if}" data-sbc-layout="{$sbc_layout|escape:'htmlall':'UTF-8'}" hidden
  style="--sbc-bg:{$sbc.colors.bg|default:'#FFFFFF'|escape:'htmlall':'UTF-8'};--sbc-text:{$sbc.colors.text|default:'#1F2937'|escape:'htmlall':'UTF-8'};--sbc-accept-bg:{$sbc.colors.accept_bg|default:'#20BF6B'|escape:'htmlall':'UTF-8'};--sbc-accept-text:{$sbc.colors.accept_text|default:'#FFFFFF'|escape:'htmlall':'UTF-8'};--sbc-reject-bg:{$sbc.colors.reject_bg|default:'#20BF6B'|escape:'htmlall':'UTF-8'};--sbc-reject-text:{$sbc.colors.reject_text|default:'#FFFFFF'|escape:'htmlall':'UTF-8'};--sbc-custom-bg:{$sbc.colors.custom_bg|default:'#FFFFFF'|escape:'htmlall':'UTF-8'};--sbc-custom-text:{$sbc.colors.custom_text|default:'#000000'|escape:'htmlall':'UTF-8'};--sbc-custom-border:{$sbc.colors.custom_border|default:'#7A7A7A'|escape:'htmlall':'UTF-8'};--sbc-ov:{$sbc.overlay_opacity|default:'0.5'|escape:'htmlall':'UTF-8'}">
  {if !empty($sbc.custom_css)}<style>{$sbc.custom_css|replace:'<':'\\3C ' nofilter}</style>{/if}
  <div class="sbc-overlay" aria-hidden="true"></div>
  <div class="sbc-dialog" role="dialog" aria-modal="true" aria-labelledby="sbc-title" tabindex="-1">
    <div class="sbc-head">
      <h2 id="sbc-title" class="sbc-title">{l s='Cookie management' mod='sbcookies'}</h2>
      <button type="button" class="sbc-close" data-sbc-action="close" aria-label="{l s='Close' mod='sbcookies'}" hidden><span aria-hidden="true">&times;</span></button>
    </div>

    <div class="sbc-layer" data-sbc-layer="1">
      <div class="sbc-scroll">
        <div class="sbc-text">{$sbc.text nofilter}</div>
        {if !empty($sbc.policy_url)}
          <p class="sbc-policy"><a href="{$sbc.policy_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">{l s='Read our cookie policy' mod='sbcookies'}<span class="sbc-sr"> {l s='(opens in a new tab)' mod='sbcookies'}</span></a></p>
        {/if}
      </div>
      <div class="sbc-actions">
        <button type="button" class="sbc-btn sbc-btn--accept" data-sbc-action="accept">{l s='Accept all' mod='sbcookies'}</button>
        <button type="button" class="sbc-btn sbc-btn--reject" data-sbc-action="reject">{l s='Reject all' mod='sbcookies'}</button>
        <button type="button" class="sbc-btn sbc-btn--custom" data-sbc-action="custom">{l s='Customize' mod='sbcookies'}</button>
      </div>
    </div>

    <div class="sbc-layer" data-sbc-layer="2" hidden>
      <div class="sbc-scroll">
        <button type="button" class="sbc-back" data-sbc-action="back" hidden>&larr; {l s='Back' mod='sbcookies'}</button>
        <p class="sbc-intro" tabindex="-1" data-sbc-focus>{l s='Choose the categories of cookies you accept. You can change your choices at any time.' mod='sbcookies'}</p>
        <ul class="sbc-fins">
          {foreach from=$sbc.finalities item=sbc_f}
            <li class="sbc-fin">
              <div class="sbc-fin-head">
                <label class="sbc-fin-name" for="sbc-f-{$sbc_f.id|escape:'htmlall':'UTF-8'}">{$sbc_f.name|escape:'htmlall':'UTF-8'}</label>
                {if !empty($sbc_f.technical)}<span class="sbc-always" id="sbc-a-{$sbc_f.id|escape:'htmlall':'UTF-8'}">{l s='Always active' mod='sbcookies'}</span>{/if}
                <span class="sbc-sw">
                  <input type="checkbox" role="switch" id="sbc-f-{$sbc_f.id|escape:'htmlall':'UTF-8'}" data-sbc-finality="{$sbc_f.id|escape:'htmlall':'UTF-8'}"{if !empty($sbc_f.technical)} checked disabled aria-describedby="sbc-a-{$sbc_f.id|escape:'htmlall':'UTF-8'}"{/if}>
                  <span class="sbc-track" aria-hidden="true"></span>
                </span>
              </div>
              {if !empty($sbc_f.description) || !empty($sbc_f.cookies)}
                <details class="sbc-details">
                  <summary>{l s='Details' mod='sbcookies'}</summary>
                  {if !empty($sbc_f.description)}<div class="sbc-desc">{$sbc_f.description nofilter}</div>{/if}
                  {if !empty($sbc_f.cookies)}
                    <ul class="sbc-cookies">
                      {foreach from=$sbc_f.cookies item=sbc_c}
                        <li class="sbc-cookie">
                          <span class="sbc-cookie-name">{$sbc_c.name|escape:'htmlall':'UTF-8'}</span>
                          <dl>
                            {if !empty($sbc_c.provider)}
                              <dt>{l s='Provider' mod='sbcookies'}</dt>
                              <dd>{if !empty($sbc_c.provider_url) && $sbc_c.provider_url|truncate:4:'':true|lower == 'http'}<a href="{$sbc_c.provider_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">{$sbc_c.provider|escape:'htmlall':'UTF-8'}</a>{else}{$sbc_c.provider|escape:'htmlall':'UTF-8'}{/if}</dd>
                            {/if}
                            {if !empty($sbc_c.purpose)}<dt>{l s='Purpose' mod='sbcookies'}</dt><dd>{$sbc_c.purpose|escape:'htmlall':'UTF-8'}</dd>{/if}
                            {if !empty($sbc_c.expiry)}<dt>{l s='Duration' mod='sbcookies'}</dt><dd>{$sbc_c.expiry|escape:'htmlall':'UTF-8'}</dd>{/if}
                          </dl>
                        </li>
                      {/foreach}
                    </ul>
                  {/if}
                </details>
              {/if}
            </li>
          {/foreach}
        </ul>
      </div>
      <div class="sbc-actions">
        <button type="button" class="sbc-btn sbc-btn--custom" data-sbc-action="save">{l s='Save my choices' mod='sbcookies'}</button>
        <button type="button" class="sbc-btn sbc-btn--accept" data-sbc-action="accept">{l s='Accept all' mod='sbcookies'}</button>
        <button type="button" class="sbc-btn sbc-btn--reject" data-sbc-action="reject">{l s='Reject all' mod='sbcookies'}</button>
      </div>
    </div>
  </div>
</div>
