<script setup>
import { computed } from 'vue';
import { Head } from '@statamic/cms/inertia';
import { Alert, Badge, Button, Description, Header, Panel } from '@statamic/cms/ui';

const props = defineProps({
    settingsUrl: { type: String, default: null },
    collections: { type: Array, default: () => [] },
    forms: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
    publishedDefaults: { type: Boolean, default: false },
    engine: { type: Object, default: () => ({}) },
});

const empty = computed(() => !props.collections.length && !props.forms.length);
const missing = computed(() => [...props.collections, ...props.forms].filter((row) => !row.templateFound));

function templateLabel(row) {
    return row.template ?? __('Built-in template');
}
</script>

<template>
    <Head :title="__('PDF Generator')" />

    <div class="max-w-page mx-auto" data-max-width-wrapper>
        <Header :title="__('PDF Generator')" icon="pdf">
            <Button v-if="settingsUrl" :href="settingsUrl" icon="cog" :text="__('Settings')" variant="primary" />
        </Header>

        <Description
            class="-mt-4 mb-6"
            :text="__('PDFs of entries and form submissions, made from Antlers templates on your own server. Nothing is sent to another host.')"
        />

        <Alert
            v-if="empty"
            variant="tip"
            class="mb-6"
            :heading="__('Nothing is set up yet')"
            :text="__('Add a collection in the settings to get a Download PDF action for its entries, or a form to attach a PDF of each submission to its emails.')"
        />

        <Alert
            v-if="missing.length"
            variant="error"
            class="mb-6"
            :heading="__('A template is missing')"
            :text="__('These PDFs cannot be made until the template is back or another one is chosen in the settings: :names.', { names: missing.map((row) => row.title).join(', ') })"
        />

        <Panel class="mb-6" :heading="__('Entries')" icon="collections">
            <div v-if="!collections.length" class="px-4 pb-4 text-sm text-gray-600 dark:text-gray-400">
                {{ __('No collection has PDFs yet.') }}
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-start text-xs text-gray-600 dark:text-gray-400">
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Collection') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Template') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Paper') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Public link') }}</th>
                            <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('Preview') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">
                        <tr v-for="row in collections" :key="row.handle">
                            <td class="px-4 py-3 align-top">
                                <a v-if="row.url" :href="row.url" class="font-medium hover:underline">{{ row.title }}</a>
                                <span v-else class="font-medium">{{ row.title }}</span>
                                <div v-if="!row.exists" class="text-xs text-red-700 dark:text-red-400">{{ __('This collection no longer exists.') }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <code v-if="row.template" class="text-xs">{{ row.template }}</code>
                                <span v-else>{{ templateLabel(row) }}</span>
                                <Badge v-if="!row.templateFound" class="ms-2" color="red" size="sm" :text="__('Not found')" />
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap">{{ row.paper }}, {{ row.orientation.toLowerCase() }}</td>
                            <td class="px-4 py-3 align-top">
                                <Badge v-if="row.public" color="green" size="sm" :text="__('On')" />
                                <Badge v-else size="sm" :text="__('Off')" />
                                <div v-if="row.public && !row.routed" class="mt-1 text-xs text-gray-600 dark:text-gray-400">
                                    {{ __('Its entries have no pages of their own, so there are no public links.') }}
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top text-end">
                                <Button
                                    v-if="row.preview && row.templateFound"
                                    :href="row.preview.url"
                                    target="_blank"
                                    size="sm"
                                    icon="pdf"
                                    :text="__('Preview')"
                                    :aria-label="__('Preview the PDF of :title', { title: row.preview.title })"
                                />
                                <span v-else-if="!row.preview" class="text-xs text-gray-600 dark:text-gray-400">{{ __('No entries yet') }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <Panel class="mb-6" :heading="__('Form submissions')" icon="forms">
            <div v-if="!forms.length" class="px-4 pb-4 text-sm text-gray-600 dark:text-gray-400">
                {{ __('No form attaches a PDF yet.') }}
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs text-gray-600 dark:text-gray-400">
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Form') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Template') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Paper') }}</th>
                            <th scope="col" class="px-4 py-2 text-start font-medium">{{ __('Attached to') }}</th>
                            <th scope="col" class="px-4 py-2 text-end font-medium">{{ __('Preview') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800 border-t border-gray-100 dark:border-gray-800">
                        <tr v-for="row in forms" :key="row.handle">
                            <td class="px-4 py-3 align-top">
                                <a v-if="row.url" :href="row.url" class="font-medium hover:underline">{{ row.title }}</a>
                                <span v-else class="font-medium">{{ row.title }}</span>
                                <div v-if="!row.exists" class="text-xs text-red-700 dark:text-red-400">{{ __('This form no longer exists.') }}</div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <code v-if="row.template" class="text-xs">{{ row.template }}</code>
                                <span v-else>{{ templateLabel(row) }}</span>
                                <Badge v-if="!row.templateFound" class="ms-2" color="red" size="sm" :text="__('Not found')" />
                            </td>
                            <td class="px-4 py-3 align-top whitespace-nowrap">{{ row.paper }}, {{ row.orientation.toLowerCase() }}</td>
                            <td class="px-4 py-3 align-top">
                                <span v-if="row.emails">{{ row.emails === 1 ? __('1 email') : __(':count emails', { count: row.emails }) }}</span>
                                <span v-else class="text-amber-700 dark:text-amber-400">{{ __('This form sends no emails yet.') }}</span>
                            </td>
                            <td class="px-4 py-3 align-top text-end">
                                <Button
                                    v-if="row.preview && row.templateFound"
                                    :href="row.preview.url"
                                    target="_blank"
                                    size="sm"
                                    icon="pdf"
                                    :text="__('Preview')"
                                    :aria-label="__('Preview the PDF of the submission from :date', { date: row.preview.title })"
                                />
                                <span v-else-if="!row.preview" class="text-xs text-gray-600 dark:text-gray-400">
                                    {{ row.stores ? __('No submissions yet') : __('Submissions are not stored, so there is nothing to preview') }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Panel>

        <div class="grid gap-6 md:grid-cols-2 mb-8">
            <Panel :heading="__('Templates')" icon="file-content-list">
                <div class="px-4 pb-4 text-sm space-y-3">
                    <p>{{ __('Your own templates are Antlers views in resources/views/pdf. They get every field of the entry or submission, like a page of your site.') }}</p>
                    <div v-if="templates.length" class="flex flex-wrap gap-1.5">
                        <code v-for="template in templates" :key="template" class="text-xs">{{ template }}</code>
                    </div>
                    <p v-else class="text-gray-600 dark:text-gray-400">{{ __('There are none yet, so the built-in templates are used.') }}</p>
                    <p v-if="publishedDefaults" class="text-gray-600 dark:text-gray-400">
                        {{ __('Your copies of the built-in templates in resources/views/vendor/statamic-pdf-generator are used in their place.') }}
                    </p>
                    <p v-else class="text-gray-600 dark:text-gray-400">
                        {{ __('To change the built-in templates, copy them into your site:') }}
                        <code class="text-xs">php artisan vendor:publish --tag=statamic-pdf-generator-templates</code>
                    </p>
                </div>
            </Panel>

            <Panel :heading="__('PDF engine')" icon="cog">
                <dl class="px-4 pb-4 text-sm grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                    <dt class="text-gray-600 dark:text-gray-400">{{ __('Engine') }}</dt>
                    <dd>dompdf {{ engine.dompdf }}</dd>
                    <dt class="text-gray-600 dark:text-gray-400">{{ __('Remote files') }}</dt>
                    <dd>{{ __('Never loaded. Images and fonts come from your public folder.') }}</dd>
                    <dt class="text-gray-600 dark:text-gray-400">{{ __('Images') }}</dt>
                    <dd>
                        <Badge v-if="engine.gd" color="green" size="sm" :text="__('GD installed')" />
                        <span v-else class="text-amber-700 dark:text-amber-400">{{ __('The PHP extension GD is missing. JPEG images work; PNG, GIF and WebP images need GD.') }}</span>
                    </dd>
                    <dt class="text-gray-600 dark:text-gray-400">{{ __('Font cache') }}</dt>
                    <dd>
                        <Badge v-if="engine.fontCache" color="green" size="sm" :text="__('Writable')" />
                        <span v-else class="text-red-700 dark:text-red-400">{{ __('storage/framework/cache/pdf-generator is not writable. Fonts of your own cannot be used until it is.') }}</span>
                    </dd>
                </dl>
            </Panel>
        </div>
    </div>
</template>
