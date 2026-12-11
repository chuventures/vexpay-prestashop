{**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div class="card mt-2" id="vexpay-order">
  <div class="card-header"><h3 class="card-header-title">VEX Pay</h3></div>
  <div class="card-body">
    <p class="mb-1"><strong>{l s='Referencia' mod='vexpay'}:</strong> {$vexpay_reference|escape:'html':'UTF-8'}</p>
    <p class="mb-1"><strong>{l s='Estado en VEX Pay' mod='vexpay'}:</strong> {if $vexpay_status}{$vexpay_status|escape:'html':'UTF-8'}{else}{l s='sin pago aún' mod='vexpay'}{/if}</p>
    {if $vexpay_payment_id}
      <p class="mb-1"><strong>{l s='Id del pago' mod='vexpay'}:</strong> {$vexpay_payment_id|escape:'html':'UTF-8'}</p>
      <p class="mb-0"><strong>{l s='Método' mod='vexpay'}:</strong> {$vexpay_method|escape:'html':'UTF-8'}</p>
    {/if}
  </div>
</div>
