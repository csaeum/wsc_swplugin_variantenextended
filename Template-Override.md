# Template-Override: Varianten-Artikelnummern im Storefront anzeigen

Fertige Kopiervorlagen liegen unter [`docs/examples/`](docs/examples/README.md)
(Verzeichnisstruktur = Zielpfad im Theme).

Das Plugin liefert **kein** eigenes Storefront-Template – die Ausgabe muss im
Theme per Override ergänzt werden. Es gibt zwei Datenquellen:

| Funktion | Event / Subscriber | Twig-Variable | Entity-Typ |
|---|---|---|---|
| 1 – Varianten im Listing | `ProductListingResultEvent` / `VariantenListingSubscriber` | `product.children` | `SalesChannelProductEntity`, nur verkaufbare Varianten |
| 6 – Varianten auf der Detailseite | `ProductPageLoadedEvent` / `VariantenDetailSubscriber` | `page.product.children` | `SalesChannelProductEntity` (mit `calculatedPrice`, `translated`, `cover`, `options`) |

**Hinweis:** Die Children werden vollständig geladen (kein Partial-Loading). An
`product.children` sind also `productNumber`, `name`, `price` usw. verfügbar; an
`page.product.children` zusätzlich `calculatedPrice`, `cover` und `options`.

Läuft stattdessen Funktion 1's zweiter Zweig, das kategoriebasierte
Variantenlisting (`isCategoryVariantenListing()`), werden die Varianten direkt als
eigenständige Produkte gelistet. Produkte ohne Varianten bleiben erhalten. Dann existiert
`product.children` nicht – die Artikelnummer steht direkt an `product.productNumber`.

---

## 1. Listing (Kategorieseite)

Voraussetzung: Karte 1 (`variantenExtendedActive`) ist aktiv.

Override an der Produkt-Box, z. B.
`Resources/views/storefront/component/product/card/box-standard.html.twig`.

### Variante A – kommaseparierte SKUs als `data-sku`-Attribut (z. B. Trusted-Shops-Widget)

```twig
{% sw_extends '@Storefront/storefront/component/product/card/box-standard.html.twig' %}

{% block component_product_box %}
    {% if product.children is defined and product.children is not empty %}
        {% set wscVariantSkus = product.children|map(v => v.productNumber)|join(',') %}
    {% endif %}
    <div{% if wscVariantSkus is defined %} data-sku="{{ wscVariantSkus }}"{% endif %}>
        {{ parent() }}
    </div>
{% endblock %}
```

### Variante B – sichtbare Liste

**Wichtig:** nicht in `component_product_box_name` rendern – Shopwares
`_product-box.scss` beschneidet `.product-name` per `-webkit-line-clamp: 2` auf
zwei Zeilen (`overflow: hidden`). Inhalt dort ist im DOM vorhanden, wird aber
visuell abgeschnitten. Deshalb einen eigenen Block außerhalb nutzen:

```twig
{% sw_extends '@Storefront/storefront/component/product/card/box-standard.html.twig' %}

{% block component_product_box_description %}
    {{ parent() }}

    {% if product.children is defined and product.children is not empty %}
        <ul class="wsc-variant-skus list-unstyled small text-muted mt-1">
            {% for child in product.children|sort((a, b) => a.productNumber <=> b.productNumber) %}
                <li class="wsc-variant-sku">{{ child.productNumber }}</li>
            {% endfor %}
        </ul>
    {% endif %}
{% endblock %}
```

---

## 2. Produktdetailseite

Voraussetzung: Karte 5 (`variantenDetailActive`) ist aktiv.

Override auf **Seiten-Ebene** – dort ist `page` im Scope:
`Resources/views/storefront/page/content/product-detail.html.twig`.

```twig
{% sw_extends '@Storefront/storefront/page/content/product-detail.html.twig' %}

{% block page_content_blocks %}
    {{ parent() }}

    {% if page.product.children is defined and page.product.children is not empty %}
        <div class="wsc-variant-numbers container">
            <h4>{{ 'detail.productNumberLabel'|trans|sw_sanitize }}</h4>
            <ul class="list-unstyled">
                {% for variant in page.product.children %}
                    <li>
                        <span class="wsc-variant-number">{{ variant.productNumber }}</span>
                        {%- if variant.translated.name %} &ndash; {{ variant.translated.name }}{% endif -%}
                        {%- if variant.calculatedPrice %}
                            <span class="wsc-variant-price">{{ variant.calculatedPrice.unitPrice|currency }}</span>
                        {% endif -%}
                    </li>
                {% endfor %}
            </ul>
        </div>
    {% endif %}
{% endblock %}
```

Nur die reine SKU-Liste: den `<li>`-Inhalt auf `{{ variant.productNumber }}` reduzieren.

**Nicht** in einem CMS-Element (z. B. `buy_widget_ordernumber_container`) rendern –
dort läuft der Code im Element-Scope und `product` ist nicht garantiert dieselbe
Instanz, auf die `VariantenDetailSubscriber::setChildren()` gewirkt hat. Die
Seiten-Ebene ist der zuverlässige Ort.
