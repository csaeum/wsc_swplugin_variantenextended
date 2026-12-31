/*
 * This file is part of wsc_swplugin_variantenextended.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

import template from './wsc-varianten-extended-index.html.twig';
import './wsc-varianten-extended-index.scss';
import { runInBatches } from './batch';

const { Component, Mixin } = Shopware;
const { Criteria, EntityCollection } = Shopware.Data;

Component.register('wsc-varianten-extended-index', {
    template,

    inject: ['wscVariantPositionSyncService', 'wscVariantUpdateService', 'wscVariantImageService', 'repositoryFactory'],

    mixins: [
        Mixin.getByName('notification')
    ],

    data() {
        return {
            // Karte 1: Variantenposition-Sync
            syncMode: 'all', // 'all' | 'selected'
            syncProducts: null,
            syncDryRun: true,
            syncIsLoading: false,
            syncShowConfirm: false,
            syncShowResults: false,
            syncResult: null,
            // Karte 2: Varianten-Updater (Namen & Nummern)
            updaterMode: 'all',
            updaterProducts: null,
            updaterDryRun: true,
            updaterIsLoading: false,
            updaterShowConfirm: false,
            updaterShowResults: false,
            updaterResult: null,
            // Karte 3: Varianten-Bilder
            imageMode: 'all',
            imageProducts: null,
            imageDryRun: true,
            imageIncludeParent: false,
            imageIsLoading: false,
            imageShowConfirm: false,
            imageShowResults: false,
            imageResult: null
        };
    },

    computed: {
        productRepository() {
            return this.repositoryFactory.create('product');
        },

        productCriteria() {
            // Nur Vaterartikel mit Varianten zur Auswahl anbieten
            const criteria = new Criteria(1, 25);
            criteria.addFilter(Criteria.equals('parentId', null));
            criteria.addFilter(Criteria.range('childCount', { gt: 0 }));
            return criteria;
        },

        modeOptions() {
            return [
                { value: 'selected', label: this.$tc('wsc-varianten-extended.common.modeSelected') },
                { value: 'all', label: this.$tc('wsc-varianten-extended.common.modeAll') }
            ];
        }
    },

    created() {
        this.syncProducts = this.createProductCollection();
        this.updaterProducts = this.createProductCollection();
        this.imageProducts = this.createProductCollection();
    },

    methods: {
        createProductCollection() {
            return new EntityCollection('/product', 'product', Shopware.Context.api, this.productCriteria);
        },

        async getAllParentProductIds() {
            const criteria = new Criteria(1, null);
            criteria.addFilter(Criteria.equals('parentId', null));
            criteria.addFilter(Criteria.range('childCount', { gt: 0 }));

            const result = await this.productRepository.searchIds(criteria);

            return result.data;
        },

        // --- Variantenposition-Sync ---
        onSyncModeChange(value) {
            this.syncMode = value;
            this.syncShowConfirm = false;
        },

        onSyncProductsChange(collection) {
            this.syncProducts = collection;
        },

        onSyncExecute() {
            if (this.syncMode === 'all') {
                this.syncShowConfirm = true;
                return;
            }
            this.runSync();
        },

        onSyncConfirmAll() {
            this.syncShowConfirm = false;
            this.runSync();
        },

        async runSync() {
            const productIds = this.syncProducts.getIds();

            if (this.syncMode === 'selected' && productIds.length === 0) {
                this.createNotificationWarning({ message: this.$tc('wsc-varianten-extended.common.noSelection') });
                return;
            }

            this.syncIsLoading = true;
            this.syncShowResults = false;

            try {
                const payload = { dryRun: this.syncDryRun };
                if (this.syncMode === 'all') {
                    payload.allProducts = true;
                } else {
                    payload.productIds = productIds;
                }

                const result = await this.wscVariantPositionSyncService.sync(payload);

                this.syncResult = result.data;
                this.syncShowResults = true;

                if (result.success && (this.syncResult.active || this.syncDryRun)) {
                    const key = this.syncDryRun
                        ? 'wsc-varianten-extended.sync.notifications.previewSuccess'
                        : 'wsc-varianten-extended.sync.notifications.success';
                    this.createNotificationSuccess({ message: this.$tc(key, this.syncResult.updatedCount) });
                }
            } catch (error) {
                this.createNotificationError({ message: this.$tc('wsc-varianten-extended.sync.notifications.error') });
                console.error('Variant position sync error:', error);
            } finally {
                this.syncIsLoading = false;
            }
        },

        onSyncReset() {
            this.syncMode = 'all';
            this.syncProducts = this.createProductCollection();
            this.syncDryRun = true;
            this.syncShowConfirm = false;
            this.syncShowResults = false;
            this.syncResult = null;
        },

        // --- Varianten-Updater ---
        onUpdaterModeChange(value) {
            this.updaterMode = value;
            this.updaterShowConfirm = false;
        },

        onUpdaterProductsChange(collection) {
            this.updaterProducts = collection;
        },

        onUpdaterExecute() {
            if (this.updaterMode === 'all') {
                this.updaterShowConfirm = true;
                return;
            }
            this.runUpdater();
        },

        onUpdaterConfirmAll() {
            this.updaterShowConfirm = false;
            this.runUpdater();
        },

        async runUpdater() {
            const productIds = this.updaterProducts.getIds();

            if (this.updaterMode === 'selected' && productIds.length === 0) {
                this.createNotificationWarning({ message: this.$tc('wsc-varianten-extended.common.noSelection') });
                return;
            }

            this.updaterIsLoading = true;
            this.updaterShowResults = false;

            try {
                const ids = this.updaterMode === 'all' ? await this.getAllParentProductIds() : productIds;
                if (ids.length === 0) {
                    this.createNotificationWarning({ message: this.$tc('wsc-varianten-extended.common.noSelection') });
                    return;
                }

                const dryRun = this.updaterDryRun;
                const result = await runInBatches(
                    ids,
                    (batch) => this.wscVariantUpdateService.update({ dryRun, productIds: batch }),
                    (total) => {
                        this.updaterResult = total;
                        this.updaterShowResults = true;
                    }
                );

                if (result.success) {
                    const key = this.updaterDryRun
                        ? 'wsc-varianten-extended.updater.notifications.previewSuccess'
                        : 'wsc-varianten-extended.updater.notifications.success';
                    this.createNotificationSuccess({ message: this.$tc(key, this.updaterResult.variantsUpdated) });
                }
            } catch (error) {
                this.createNotificationError({ message: this.$tc('wsc-varianten-extended.updater.notifications.error') });
                console.error('Variant updater error:', error);
            } finally {
                this.updaterIsLoading = false;
            }
        },

        onUpdaterReset() {
            this.updaterMode = 'all';
            this.updaterProducts = this.createProductCollection();
            this.updaterDryRun = true;
            this.updaterShowConfirm = false;
            this.updaterShowResults = false;
            this.updaterResult = null;
        },

        // --- Varianten-Bilder ---
        onImageModeChange(value) {
            this.imageMode = value;
            this.imageShowConfirm = false;
        },

        onImageProductsChange(collection) {
            this.imageProducts = collection;
        },

        onImageExecute() {
            if (this.imageMode === 'all') {
                this.imageShowConfirm = true;
                return;
            }
            this.runImages();
        },

        onImageConfirmAll() {
            this.imageShowConfirm = false;
            this.runImages();
        },

        async runImages() {
            const productIds = this.imageProducts.getIds();

            if (this.imageMode === 'selected' && productIds.length === 0) {
                this.createNotificationWarning({ message: this.$tc('wsc-varianten-extended.common.noSelection') });
                return;
            }

            this.imageIsLoading = true;
            this.imageShowResults = false;

            try {
                const ids = this.imageMode === 'all' ? await this.getAllParentProductIds() : productIds;
                if (ids.length === 0) {
                    this.createNotificationWarning({ message: this.$tc('wsc-varianten-extended.common.noSelection') });
                    return;
                }

                const settings = { dryRun: this.imageDryRun, includeParentImages: this.imageIncludeParent };
                const result = await runInBatches(
                    ids,
                    (batch) => this.wscVariantImageService.assign({ ...settings, productIds: batch }),
                    (total) => {
                        this.imageResult = total;
                        this.imageShowResults = true;
                    }
                );

                if (result.success) {
                    const key = this.imageDryRun
                        ? 'wsc-varianten-extended.images.notifications.previewSuccess'
                        : 'wsc-varianten-extended.images.notifications.success';
                    this.createNotificationSuccess({ message: this.$tc(key, this.imageResult.variantsWithImages) });
                }
            } catch (error) {
                this.createNotificationError({ message: this.$tc('wsc-varianten-extended.images.notifications.error') });
                console.error('Variant image error:', error);
            } finally {
                this.imageIsLoading = false;
            }
        },

        onImageReset() {
            this.imageMode = 'all';
            this.imageProducts = this.createProductCollection();
            this.imageDryRun = true;
            this.imageIncludeParent = false;
            this.imageShowConfirm = false;
            this.imageShowResults = false;
            this.imageResult = null;
        }
    }
});
