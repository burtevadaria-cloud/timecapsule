## capsule.opened

Событие сообщает об автоматическом открытии капсул, время открытия которых наступило.

**Инициатор:** EventBridge Scheduler (`timecapsule-dev-open-capsules`).

**Обработчик:** Lambda `timecapsule-dev-opener`.

**Периодичность:** один раз в минуту.

**Тема SNS:** `timecapsule-dev-events`.

### Формат результата Lambda

```json
{
    "type": "capsule.opened",
    "opened_count": 1,
    "opened_capsules": [
        {
            "capsule_id": 48,
            "event_id": "capsule.opened:48"
        }
    ]
}
```

| Поле | Тип | Описание |
|---|---|---|
| type | string | Тип события |
| opened_count | integer | Количество открытых капсул |
| opened_capsules | array | Список открытых капсул |
| capsule_id | integer | Идентификатор капсулы |
| event_id | string | Уникальный идентификатор события |

### Формат сообщения в SNS

Публикация выполняется службой Lambda через On-success Destination. Результат функции передаётся внутри поля `responsePayload` записи об асинхронном вызове.

Сокращённый пример сообщения:

```json
{
    "version": "1.0",
    "requestContext": {
        "condition": "Success"
    },
    "responsePayload": {
        "type": "capsule.opened",
        "opened_count": 1,
        "opened_capsules": [
            {
                "capsule_id": 48,
                "event_id": "capsule.opened:48"
            }
        ]
    }
}
```

### Фильтрация email-уведомлений

Область фильтрации: `MessageBody`.

```json
{
    "responsePayload": {
        "type": ["capsule.opened"],
        "opened_count": [
            {
                "numeric": [">", 0]
            }
        ]
    }
}
```

Фильтр пропускает только результаты, содержащие хотя бы одну открытую капсулу. Пустые результаты успешных вызовов не отправляются на электронную почту.

### Защита от повторной обработки

Открываются только капсулы, у которых `opened_at IS NULL` и время открытия уже наступило.

Обновление капсул и создание уведомлений выполняются в одной транзакции PostgreSQL.

Уникальный идентификатор уведомления формируется по шаблону `capsule.opened:<capsule_id>`.

### Обработка ошибок

Если PostgreSQL недоступна, функция завершает выполнение с ошибкой. При последующих вызовах после восстановления доступности базы оставшиеся закрытые капсулы будут обработаны.

Если открытие капсул завершилось успешно, но доставка результата в SNS не удалась, изменения в PostgreSQL сохраняются, однако email-уведомление может быть потеряно.