<script setup>
import DownloadLegalPdfButton from '@/Components/DownloadLegalPdfButton.vue';
import PrivacyPolicyEn from '@/Components/PrivacyPolicyEn.vue';
import PublicSiteFooter from '@/Components/PublicSiteFooter.vue';
import PublicSiteHeader from '@/Components/PublicSiteHeader.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps({
    appName: {
        type: String,
        default: 'CRM',
    },
    supportTelegramUsername: {
        type: String,
        default: 'ErlanProtask_bot',
    },
    newsGroupUrl: {
        type: String,
        default: 'https://t.me/+XAExfDN7j8Q1NWRi',
    },
});

const { t, locale } = useI18n();

const supportBotHandle = computed(() =>
    `@${String(props.supportTelegramUsername || 'ErlanProtask_bot').replace(/^@/, '')}`,
);

const supportBotUrl = computed(
    () =>
        `https://t.me/${String(props.supportTelegramUsername || 'ErlanProtask_bot').replace(/^@/, '')}`,
);
</script>

<template>
    <Head :title="t('privacy.title')" />

    <div class="min-h-screen bg-[#f3f7fd] font-landing text-[#0e1b33]">
        <PublicSiteHeader variant="landing" />

        <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
            <div
                id="privacy-document"
                class="rounded-3xl bg-white px-6 py-8 shadow-[0_18px_40px_-28px_rgba(15,23,42,0.35)] ring-1 ring-slate-200/80 sm:px-10"
            >
            <h1 class="text-2xl font-bold text-slate-900">
                {{ t('privacy.title') }}
            </h1>
            <p class="mt-2 text-sm text-slate-500">
                {{ t('privacy.updatedFixed') }}
            </p>
            <p v-if="locale === 'en'" class="mt-2 text-xs text-amber-700">
                {{ t('privacy.authoritativeNote') }}
            </p>

            <div v-if="locale !== 'en'" class="prose prose-slate mt-8 max-w-none text-sm leading-relaxed">
                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        1. Общие положения
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Настоящая политика описывает, как сервис
                        <strong>{{ appName }}</strong> (далее — «Сервис»),
                        доступный по адресу
                        <strong>https://crm.erlanpro.kg</strong>, обрабатывает
                        персональные и иные данные пользователей и данные,
                        поступающие через интеграции с мессенджерами и внешними
                        сервисами.
                    </p>
                    <p class="mt-3 text-slate-600">
                        Оператор данных аккаунта CRM:
                        <strong>ИП АСАНАЛИЕВ ЭРЛАН МАЛИКОВИЧ</strong>
                        (сервис ErlanPro, https://crm.erlanpro.kg). ПИН:
                        21706199700221. По вопросам конфиденциальности,
                        удаления данных и иным проблемам пишите в Telegram:
                        <a
                            :href="supportBotUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >{{ supportBotHandle }}</a
                        >.
                        <Link
                            href="/legal"
                            class="text-[#2f6bff] hover:underline"
                        >
                            Реквизиты ИП
                        </Link>.
                    </p>
                    <p class="mt-3 text-slate-600">
                        Используя Сервис, вы подтверждаете, что ознакомились с
                        настоящей Политикой. Обработка данных также
                        регулируется
                        <Link
                            href="/terms"
                            class="text-[#2f6bff] hover:underline"
                            >Пользовательским соглашением</Link
                        >.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        2. Роли сторон при обработке данных
                    </h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            <strong>Оператор</strong> самостоятельно определяет
                            цели и средства обработки данных аккаунта CRM
                            (регистрация, авторизация, тарифы, техническая
                            поддержка, безопасность).
                        </li>
                        <li>
                            <strong>Клиент (компания)</strong>, использующая
                            Сервис, самостоятельно определяет цели обработки
                            данных своих конечных клиентов, лидов и
                            корреспондентов в мессенджерах. В отношении таких
                            данных Оператор действует как обработчик по
                            поручению Клиента и в объёме, необходимом для
                            предоставления функций Сервиса.
                        </li>
                        <li>
                            Клиент несёт ответственность за законность сбора и
                            обработки данных своих конечных клиентов, наличие
                            необходимых согласий (в том числе на рассылки) и
                            содержание переписки.
                        </li>
                    </ul>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        3. Какие данные мы обрабатываем
                    </h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            Данные аккаунта CRM: имя, email, пароль (в
                            хешированном виде), данные компании, сотрудников
                            (включая роли и Telegram username при указании),
                            клиентов и сделок, введённые пользователем, в том
                            числе пользовательские поля.
                        </li>
                        <li>
                            Данные мессенджеров: сообщения и метаданные
                            переписок (имя/идентификатор участника, текст,
                            вложения, время, статус прочтения, назначение
                            менеджеру) из Instagram Direct, Facebook Messenger,
                            WhatsApp, Telegram — при подключении соответствующих
                            интеграций.
                        </li>
                        <li>
                            Данные Instagram (комментарии к публикациям): текст
                            комментария, автор, время — при использовании
                            соответствующей функции.
                        </li>
                        <li>
                            Данные интеграций: маркеры доступа и токены API
                            (Meta, Telegram, WhatsApp/Wappi, OpenAI, внешний
                            магазин и др.) в зашифрованном виде; служебные
                            метаданные подключений.
                        </li>
                        <li>
                            Данные магазина/продаж: сведения о созданных
                            продажах и черновиках, передаваемые во внешний Shop
                            API при подключении интеграции.
                        </li>
                        <li>
                            Платёжные сведения для активации подписки:
                            подтверждения оплаты, направляемые Клиентом
                            Оператору (карточные данные в Сервисе не
                            обрабатываются — оплата вне платёжного шлюза).
                        </li>
                        <li>
                            Технические данные: IP-адрес, cookies сессии,
                            журналы доступа, сведения об устройстве/браузере в
                            объёме, необходимом для работы и безопасности.
                        </li>
                    </ul>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        4. Цели обработки
                    </h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            Предоставление функций CRM: учёт клиентов, сделок,
                            задач, воронок и переписки в едином интерфейсе.
                        </li>
                        <li>
                            Синхронизация, получение и отправка сообщений через
                            API сторонних платформ от имени подключённых
                            бизнес-аккаунтов Клиента.
                        </li>
                        <li>
                            Массовые и отложенные рассылки по правилам,
                            заданным Клиентом.
                        </li>
                        <li>
                            Улучшение текста исходящих сообщений через OpenAI
                            (ChatGPT), если Клиент подключил свой API-ключ.
                        </li>
                        <li>
                            Создание продаж и передача данных во внешний
                            магазин Клиента (Shop API).
                        </li>
                        <li>
                            Учёт подписки, тарифов и лимитов; связь с Клиентом
                            по вопросам оплаты и поддержки.
                        </li>
                        <li>
                            Обеспечение безопасности, авторизации, предотвращения
                            злоупотреблений и технической поддержки Сервиса.
                        </li>
                    </ul>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        5. Интеграции со сторонними сервисами
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Для работы функций Сервиса данные могут передаваться
                        (или приниматься) через следующие категории получателей:
                    </p>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            <strong>Meta (Facebook / Instagram)</strong> —
                            OAuth, сообщения Direct/Messenger, комментарии.
                            Использование также регулируется
                            <a
                                href="https://www.facebook.com/privacy/policy/"
                                class="text-[#2f6bff] hover:underline"
                                target="_blank"
                                rel="noopener noreferrer"
                                >политикой конфиденциальности Meta</a
                            >.
                        </li>
                        <li>
                            <strong>WhatsApp</strong> — через провайдера Wappi
                            (или иного, указанного в настройках интеграции).
                        </li>
                        <li>
                            <strong>Telegram</strong> — Bot API (боты компании и
                            служебный бот/Mini App для менеджеров).
                        </li>
                        <li>
                            <strong>OpenAI</strong> — обработка текста сообщений
                            при включённой функции улучшения текста (по ключу
                            Клиента).
                        </li>
                        <li>
                            <strong>Внешний Shop API</strong> — каталог, продажи,
                            чеки — по URL и токену, указанным Клиентом.
                        </li>
                        <li>
                            <strong>Хостинг, почта, инфраструктура</strong> —
                            размещение Сервиса, доставка служебных писем
                            (подтверждение email, сброс пароля и т.п.).
                        </li>
                    </ul>
                    <p class="mt-3 text-slate-600">
                        При подключении Instagram или Facebook Messenger
                        пользователь CRM авторизуется через Meta OAuth и
                        предоставляет доступ к выбранным страницам и связанным
                        Instagram-аккаунтам. Маркеры доступа используются только
                        для функций Сервиса и не продаются третьим лицам.
                    </p>
                    <p class="mt-3 text-slate-600">
                        Клиент самостоятельно настраивает токены и права доступа
                        к сторонним сервисам и несёт ответственность за их
                        сохранность и соответствие правилам платформ.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        6. Cookies и аналогичные технологии
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Сервис использует необходимые cookies и данные сессии
                        для авторизации, поддержания входа и защиты от
                        злоупотреблений. Отключение таких cookies может сделать
                        невозможным использование личного кабинета. Аналитические
                        или рекламные трекеры третьих лиц, если будут добавлены,
                        будут описаны в обновлённой версии настоящей Политики.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        7. Сроки хранения
                    </h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            Данные аккаунта и компании хранятся в течение
                            действия договора (использования Сервиса) и в сроки,
                            необходимые для исполнения обязательств, разрешения
                            споров и соблюдения закона.
                        </li>
                        <li>
                            Сообщения мессенджера хранятся в пределах срока,
                            предусмотренного тарифом компании (например, 30, 90,
                            180 или 365 дней; на отдельных тарифах срок может
                            быть неограниченным). Сообщения старше лимита тарифа
                            могут автоматически удаляться.
                        </li>
                        <li>
                            Маркеры доступа интеграций хранятся, пока интеграция
                            подключена, и удаляются или становятся
                            недействительными при отключении.
                        </li>
                        <li>
                            Технические журналы хранятся ограниченное время,
                            необходимое для безопасности и диагностики.
                        </li>
                    </ul>
                    <p class="mt-3 text-slate-600">
                        Актуальные лимиты хранения по тарифам отображаются в
                        интерфейсе Сервиса и могут изменяться при смене тарифа.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        8. Хранение и защита
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Данные хранятся на защищённых серверах. Доступ к данным
                        компании имеют авторизованные пользователи этой компании
                        в соответствии с выданными ролями и правами, а также
                        уполномоченные сотрудники Оператора — в объёме,
                        необходимом для поддержки и обеспечения работы Сервиса.
                        Маркеры доступа и API-токены хранятся в зашифрованном
                        виде. Передача данных осуществляется по защищённым
                        каналам (HTTPS) там, где это применимо.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        9. Права субъектов данных
                    </h2>
                    <p class="mt-3 text-slate-600">
                        В отношении данных аккаунта CRM вы можете запросить
                        уточнение, исправление, ограничение обработки или
                        удаление — через настройки профиля или написав в
                        Telegram-бот поддержки
                        <a
                            :href="supportBotUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >{{ supportBotHandle }}</a
                        >.
                    </p>
                    <p class="mt-3 text-slate-600">
                        Запросы конечных клиентов компании (покупателей,
                        подписчиков в мессенджерах) о доступе или удалении их
                        данных следует направлять Клиенту — владельцу
                        соответствующей базы. Оператор содействует Клиенту в
                        исполнении таких запросов в разумные сроки при
                        наличии технической возможности.
                    </p>
                </section>

                <section id="data-deletion" class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        10. Удаление данных
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Вы можете запросить удаление своих данных или данных,
                        полученных через интеграции:
                    </p>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-slate-600">
                        <li>
                            Отключите интеграцию в разделе «Интеграции» CRM —
                            сохранённый маркер доступа будет удалён или
                            обезличен.
                        </li>
                        <li>
                            Напишите в Telegram
                            <a
                                :href="supportBotUrl"
                                class="text-[#2f6bff] hover:underline"
                                target="_blank"
                                rel="noopener noreferrer"
                                >{{ supportBotHandle }}</a
                            >
                            сообщение с текстом «Удаление данных» и укажите
                            email аккаунта CRM и/или идентификатор
                            Facebook/Instagram/Telegram. Мы обработаем запрос в
                            течение 30 календарных дней, если иное не требуется
                            законом или Meta.
                        </li>
                        <li>
                            Вы можете отозвать доступ приложения в настройках
                            Facebook: Настройки → Приложения и сайты.
                        </li>
                        <li>
                            Удаление аккаунта пользователя не всегда означает
                            немедленное удаление всех данных компании (сделки,
                            переписка, сотрудники) — для полного удаления
                            данных компании напишите в
                            <a
                                :href="supportBotUrl"
                                class="text-[#2f6bff] hover:underline"
                                target="_blank"
                                rel="noopener noreferrer"
                                >{{ supportBotHandle }}</a
                            >. После прекращения использования Сервиса данные
                            компании могут храниться ограниченное время для
                            завершения расчётов и по запросу Клиента, после чего
                            удаляются или обезличиваются, если закон не
                            требует иного.
                        </li>
                    </ul>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        11. Дети
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Сервис предназначен для использования
                        предпринимателями и организациями и не ориентирован на
                        лиц младше 18 лет. Мы сознательно не собираем
                        персональные данные детей. Если вам стало известно о
                        такой обработке — напишите в Telegram
                        <a
                            :href="supportBotUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >{{ supportBotHandle }}</a
                        >.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        12. Изменение Политики
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Оператор вправе обновлять настоящую Политику. Актуальная
                        версия публикуется на этой странице. Существенные
                        изменения дополнительно публикуются на странице
                        <Link
                            href="/updates"
                            class="text-[#2f6bff] hover:underline"
                            >/updates</Link
                        >
                        и в новостной группе Telegram
                        <a
                            :href="newsGroupUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >«Новости ErlanPro»</a
                        >
                        — дата такого уведомления фиксируется сообщением
                        Telegram. Вы можете вступить в группу по ссылке выше,
                        чтобы следить за изменениями.
                    </p>
                    <p class="mt-3 text-slate-600">
                        Продолжение использования Сервиса после публикации
                        изменений означает согласие с обновлённой Политикой,
                        если иное не требуется законом.
                    </p>
                </section>

                <section class="mb-8">
                    <h2 class="text-lg font-semibold text-slate-900">
                        13. Контакты
                    </h2>
                    <p class="mt-3 text-slate-600">
                        Поддержка и проблемы — Telegram:
                        <a
                            :href="supportBotUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >{{ supportBotHandle }}</a
                        ><br />
                        Новости и изменения правил — группа:
                        <a
                            :href="newsGroupUrl"
                            class="text-[#2f6bff] hover:underline"
                            target="_blank"
                            rel="noopener noreferrer"
                            >Новости ErlanPro</a
                        ><br />
                        Сайт:
                        <a
                            href="https://crm.erlanpro.kg"
                            class="text-[#2f6bff] hover:underline"
                            >https://crm.erlanpro.kg</a
                        >
                    </p>
                </section>
            </div>

            <PrivacyPolicyEn
                v-if="locale === 'en'"
                :app-name="appName"
                :support-bot-handle="supportBotHandle"
                :support-bot-url="supportBotUrl"
                :news-group-url="newsGroupUrl"
            />

            </div>

            <DownloadLegalPdfButton
                target-id="privacy-document"
                filename="politika-konfidencialnosti-erlanpro.pdf"
            />
        </main>

        <PublicSiteFooter variant="landing" />
    </div>
</template>
