{**
 * sbcookies - tableau des cookies déclarés, un tableau par finalité active (page CMS « politique de cookies »).
 * Variable : $sbc_table = liste de finalités {id, name, description (HTML de confiance), technical, cookies[]}.
 * Les cookies sont {name, provider, provider_url, purpose (texte brut), expiry}.
 *
 * @author    sbinfo67
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 *}
<div class="sbc-cookies-table">
{foreach from=$sbc_table item=finality}
  <section class="sbc-cookies-finality" id="sbcookies-finality-{$finality.id|intval}">
    <h3>{$finality.name|escape:'html':'UTF-8'}{if $finality.technical} <small>({l s='toujours actif' d='Modules.Sbcookies.Shop'})</small>{/if}</h3>
    {if $finality.description}<div class="sbc-cookies-description">{$finality.description nofilter}</div>{/if}
    {if $finality.cookies}
      <div class="table-responsive">
        <table class="table table-bordered">
          <caption>{l s='Cookies de la finalité' d='Modules.Sbcookies.Shop'} « {$finality.name|escape:'html':'UTF-8'} »</caption>
          <thead>
            <tr>
              <th scope="col">{l s='Cookie' d='Modules.Sbcookies.Shop'}</th>
              <th scope="col">{l s='Fournisseur' d='Modules.Sbcookies.Shop'}</th>
              <th scope="col">{l s='Finalité' d='Modules.Sbcookies.Shop'}</th>
              <th scope="col">{l s='Durée' d='Modules.Sbcookies.Shop'}</th>
            </tr>
          </thead>
          <tbody>
          {foreach from=$finality.cookies item=cookie}
            <tr>
              <th scope="row">{$cookie.name|escape:'html':'UTF-8'}</th>
              <td>{if $cookie.provider_url}<a href="{$cookie.provider_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener noreferrer">{$cookie.provider|escape:'html':'UTF-8'}</a>{else}{$cookie.provider|escape:'html':'UTF-8'}{/if}</td>
              <td>{$cookie.purpose|escape:'html':'UTF-8'}</td>
              <td>{$cookie.expiry|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
          </tbody>
        </table>
      </div>
    {else}
      <p>{l s='Aucun cookie déclaré pour cette finalité.' d='Modules.Sbcookies.Shop'}</p>
    {/if}
  </section>
{/foreach}
</div>
