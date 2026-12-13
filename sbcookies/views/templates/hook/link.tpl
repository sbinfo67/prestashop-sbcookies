{**
 * sbcookies : lien « Gérer mes cookies » (rouvre la deuxième couche du bandeau). Licence AFL-3.0.
 * Variables : $sbc_link_label (texte du lien), $sbc_link_context : account | account_block | footer | widget,
 * $sbc_theme : classic | hummingbird (mise en page du lien du bloc /mon-compte : tuile de Classic ou lien de menu de Hummingbird ; pas d'id : Hummingbird appelle le hook deux fois dans la page).
 *}
{assign var='sbc_ctx' value='widget'}
{if isset($sbc_link_context)}
  {if $sbc_link_context == 'account' || $sbc_link_context == 'account_block' || $sbc_link_context == 'footer'}{assign var='sbc_ctx' value=$sbc_link_context}{/if}
{/if}
{capture name='sbc_label'}{if !empty($sbc_link_label)}{$sbc_link_label|escape:'htmlall':'UTF-8'}{else}{l s='Manage my cookies' mod='sbcookies'}{/if}{/capture}
{if $sbc_ctx == 'account'}
  {if isset($sbc_theme) && $sbc_theme == 'hummingbird'}
    <a class="account-menu__link account-menu__link--sbcookies sbc-link sbc-link--account" href="#sbcookies" data-sbcookies-open>
      <i class="account-menu__icon material-icons" aria-hidden="true">&#xE8B8;</i>
      {$smarty.capture.sbc_label nofilter}
    </a>
  {else}
    <a class="col-lg-4 col-md-6 col-sm-6 col-xs-12 sbc-link sbc-link--account" href="#sbcookies" data-sbcookies-open>
      <span class="link-item"><i class="material-icons" aria-hidden="true">&#xE8B8;</i> {$smarty.capture.sbc_label nofilter}</span>
    </a>
  {/if}
{elseif $sbc_ctx == 'account_block'}
  <li><a class="sbc-link sbc-link--block" href="#sbcookies" data-sbcookies-open>{$smarty.capture.sbc_label nofilter}</a></li>
{elseif $sbc_ctx == 'footer'}
  <div class="col-12 text-center sbc-link-wrap"><a class="sbc-link sbc-link--footer" href="#sbcookies" data-sbcookies-open>{$smarty.capture.sbc_label nofilter}</a></div>
{else}
  <a class="sbc-link sbc-link--widget" href="#sbcookies" data-sbcookies-open>{$smarty.capture.sbc_label nofilter}</a>
{/if}
