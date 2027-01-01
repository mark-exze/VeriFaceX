@props(['url', 'logo' => null])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<img src="{{ rtrim(config('mail.brand_url'), '/').'/images/verifacex-official.png' }}" width="72" height="72" alt="VeriFaceX logo" style="display:block;width:72px;height:72px;max-height:72px;margin:0 auto 10px;border-radius:12px;">
<span style="color:#087857;font-size:24px;font-weight:700;">VeriFaceX</span>
</a>
</td>
</tr>
