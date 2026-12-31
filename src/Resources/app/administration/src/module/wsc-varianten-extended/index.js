/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

import './page/wsc-varianten-extended-index';

Shopware.Module.register('wsc-varianten-extended', {
    type: 'plugin',
    name: 'WSCVariantenExtended',
    title: 'wsc-varianten-extended.general.mainMenuItemGeneral',
    description: 'wsc-varianten-extended.general.descriptionTextModule',
    color: '#ff3d58',
    icon: 'regular-cog',

    routes: {
        index: {
            component: 'wsc-varianten-extended-index',
            path: 'index',
            meta: { privilege: 'product.editor' }
        }
    },

    // Erscheint auf der Einstellungen-Seite in der Gruppe "Erweiterungen" (kein Links-Menü)
    settingsItem: [{
        group: 'plugins',
        to: 'wsc.varianten.extended.index',
        icon: 'regular-cog',
        name: 'wsc-varianten-extended',
        label: 'wsc-varianten-extended.general.mainMenuItemGeneral',
        privilege: 'product.editor'
    }]
});
