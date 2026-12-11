{**
 * VEX Pay for PrestaShop
 *
 * @author    Chu Capital, C.A.
 * @copyright Chu Capital, C.A.
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<section class="vexpay-payment-return">
  {if $vexpay_paid}
    <p>{l s='VEX Pay confirmó tu pago del pedido %s. ¡Gracias!' sprintf=[$vexpay_reference] mod='vexpay'}</p>
  {else}
    <p>{l s='Tu pedido %s está esperando la confirmación del pago en VEX Pay. Si ya pagaste, se actualiza solo; no tienes que pagar de nuevo.' sprintf=[$vexpay_reference] mod='vexpay'}</p>
  {/if}
</section>
