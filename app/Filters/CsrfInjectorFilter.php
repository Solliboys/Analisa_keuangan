<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Menyuntikkan meta tag CSRF dan interceptor fetch/form ringan pada response HTML
 * agar seluruh request POST/AJAX terlindungi saat CSRF global aktif.
 */
class CsrfInjectorFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($request->isAJAX() || $response->getStatusCode() >= 400) {
            return null;
        }

        $contentType = strtolower((string)$response->getHeaderLine('Content-Type'));
        if ($contentType !== '' && !str_contains($contentType, 'text/html')) {
            return null;
        }

        $body = $response->getBody();
        if (!is_string($body) || $body === '' || str_contains($body, 'data-csrf-helper="1"')) {
            return null;
        }

        $bodyPos = strripos($body, '</body>');
        if ($bodyPos === false) {
            return null;
        }

        $tokenName  = esc(csrf_token());
        $headerName = esc(csrf_header());
        $tokenHash  = esc(csrf_hash());

        $snippet = "\n" . '<meta name="csrf-token-name" content="' . $tokenName . '">' . "\n"
            . '<meta name="csrf-header-name" content="' . $headerName . '">' . "\n"
            . '<meta name="csrf-token" content="' . $tokenHash . '">' . "\n"
            . '<script data-csrf-helper="1">' . "\n"
            . '(function(){'
            . 'function meta(n){var e=document.querySelector(\'meta[name="\'+n+\'"]\');return e?e.getAttribute("content"):"";}'
            . 'function attachForms(root){var tn=meta("csrf-token-name")||"csrf_test_name",tv=meta("csrf-token");if(!tv)return;(root||document).querySelectorAll("form").forEach(function(f){var m=(f.getAttribute("method")||"get").toUpperCase();if(m!=="POST")return;var inp=f.querySelector(\'input[name="\'+tn+\'"]\');if(!inp){inp=document.createElement("input");inp.type="hidden";inp.name=tn;f.appendChild(inp);}inp.value=tv;});}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",function(){attachForms(document);});}else{attachForms(document);}'
            . 'document.addEventListener("submit",function(e){if(e.target&&e.target.tagName==="FORM"){attachForms(e.target.parentNode||document);}},true);'
            . 'if(window.fetch){var _f=window.fetch;window.fetch=function(input,init){init=init||{};var url=(typeof input==="string")?input:(input&&input.url?input.url:"");var same=!url||url.indexOf("http")!==0||url.indexOf(window.location.origin)===0;var m=((init.method)||(typeof input==="object"&&input&&input.method)||"GET").toUpperCase();if(same&&["POST","PUT","DELETE","PATCH"].indexOf(m)!==-1){var hn=meta("csrf-header-name")||"X-CSRF-TOKEN",hv=meta("csrf-token");if(hv){var h=new Headers(init.headers||(typeof input==="object"&&input&&input.headers)||undefined);if(!h.has(hn)){h.set(hn,hv);}init=Object.assign({},init,{headers:h});}}return _f.call(this,input,init);};}'
            . '})();' . "\n"
            . '</script>' . "\n";

        $newBody = substr($body, 0, $bodyPos) . $snippet . substr($body, $bodyPos);
        $response->setBody($newBody);

        return null;
    }
}
