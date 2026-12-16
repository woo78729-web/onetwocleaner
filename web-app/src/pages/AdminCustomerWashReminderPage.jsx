import { useEffect, useMemo, useState } from 'react';
import { Layout } from '../components/Layout';
import { PageAlert } from '../components/PageAlert';
import { api } from '../api/client';
import { getServiceAreaLabel, getServiceAreaRegion, SERVICE_AREA_REGIONS } from '../utils/serviceAreas';

const SOURCE_OPTIONS = [
  { value: 'line', label: 'LINE', color: '#43A047' },
  { value: 'fb', label: 'FB', color: '#1E88E5' },
  { value: 'phone', label: '電聯', color: '#E53935' },
];

function sourceOption(source) {
  if (source === 'line') {
    return SOURCE_OPTIONS[0];
  }
  if (source === 'fb' || source === 'fb_ad') {
    return SOURCE_OPTIONS[1];
  }

  return SOURCE_OPTIONS[2];
}

function areaLabel(value) {
  if (!value) {
    return '—';
  }

  const label = getServiceAreaLabel(value);
  const regionKey = getServiceAreaRegion(value);
  const region = SERVICE_AREA_REGIONS.find((item) => item.key === regionKey)?.label;

  if (!region || label === '未設定') {
    return label === '未設定' ? value : label;
  }

  return `${region} ${label}`;
}

function matchesQuery(item, query) {
  if (!query) {
    return true;
  }

  const haystack = [
    item.customer_name,
    item.customer_phone,
    item.customer_address,
    item.invoice_tax_id,
    item.invoice_title,
    areaLabel(item.service_area),
    sourceOption(item.customer_source).label,
  ].join(' ').toLowerCase();

  return haystack.includes(query);
}

function CustomerTable({ items, busyKey, onContact, onClear }) {
  if (!items.length) {
    return <p className="hint">沒有符合的客戶。</p>;
  }

  return (
    <div className="table-wrap">
      <table className="data-table">
        <thead>
          <tr>
            <th>來源</th>
            <th>地區</th>
            <th>地址</th>
            <th>電話</th>
            <th>上次清洗時間</th>
            <th className="num">台數</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          {items.map((item) => {
            const source = sourceOption(item.customer_source);

            return (
            <tr key={item.customer_key}>
              <td>
                <span className="wash-reminder-source">
                  <span className="wash-reminder-source__dot" style={{ backgroundColor: source.color }} />
                  {source.label}
                </span>
              </td>
              <td>{areaLabel(item.service_area)}</td>
              <td>
                <div>{item.customer_address || '—'}</div>
                {item.customer_name ? <div className="hint">{item.customer_name}</div> : null}
              </td>
              <td>
                {item.customer_phone ? (
                  <a href={`tel:${item.customer_phone}`}>{item.customer_phone}</a>
                ) : '—'}
              </td>
              <td>
                {item.last_work_date}
                {item.contacted_on ? <div className="hint">已聯絡 {item.contacted_on}</div> : null}
              </td>
              <td className="num">{item.last_units}</td>
              <td>
                {item.due ? (
                  <button
                    type="button"
                    className="btn btn-primary btn-sm"
                    disabled={busyKey === item.customer_key}
                    onClick={() => onContact(item)}
                  >
                    已聯絡
                  </button>
                ) : item.contacted_on ? (
                  <button
                    type="button"
                    className="btn btn-secondary btn-sm"
                    disabled={busyKey === item.customer_key}
                    onClick={() => onClear(item)}
                  >
                    恢復提醒
                  </button>
                ) : null}
              </td>
            </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

export default function AdminCustomerWashReminderPage() {
  const [items, setItems] = useState([]);
  const [minUnits, setMinUnits] = useState(5);
  const [loading, setLoading] = useState(true);
  const [busyKey, setBusyKey] = useState('');
  const [query, setQuery] = useState('');
  const [sourceFilter, setSourceFilter] = useState('');
  const [showWaiting, setShowWaiting] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    let cancelled = false;

    api.getCustomerWashReminders()
      .then((result) => {
        if (cancelled) {
          return;
        }

        setItems(result.data?.items || []);
        setMinUnits(result.data?.min_units || 5);
      })
      .catch((err) => {
        if (!cancelled) {
          setError(err?.message || '回訪提醒載入失敗');
        }
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const filtered = useMemo(() => {
    const needle = query.trim().toLowerCase();

    return items.filter((item) => {
      if (sourceFilter && sourceOption(item.customer_source).value !== sourceFilter) {
        return false;
      }

      return matchesQuery(item, needle);
    });
  }, [items, query, sourceFilter]);
  const dueItems = filtered.filter((item) => item.due);
  const waitingItems = filtered.filter((item) => !item.due);

  function applyPayload(result, nextMessage) {
    setItems(result.data?.items || []);
    setMinUnits(result.data?.min_units || 5);
    setMessage(nextMessage || result.message || '');
    setError('');
    window.dispatchEvent(new Event('ac:customer-wash-reminders-refresh'));
  }

  async function handleContact(item) {
    setBusyKey(item.customer_key);
    setError('');

    try {
      const result = await api.contactCustomerWashReminder(item.customer_key);
      applyPayload(result, '已記下聯絡，一年後再提醒');
    } catch (err) {
      setError(err?.message || '無法記下聯絡');
    } finally {
      setBusyKey('');
    }
  }

  async function handleClear(item) {
    setBusyKey(item.customer_key);
    setError('');

    try {
      const result = await api.clearCustomerWashReminder(item.customer_key);
      applyPayload(result, '已恢復提醒');
    } catch (err) {
      setError(err?.message || '無法恢復提醒');
    } finally {
      setBusyKey('');
    }
  }

  return (
    <Layout title="回訪提醒">
      <PageAlert type="error" message={error} />
      <PageAlert message={message} />
      <section className="card" style={{ marginBottom: 16 }}>
        <div className="card-header">
          <div>
            <h2 className="card-title">大量客戶回訪</h2>
            <p className="hint">
              {minUnits} 台以上，或有填統編，距上次清洗滿一年的客戶。前面的顏色分辨 LINE、FB、電聯。
            </p>
          </div>
        </div>
        <div style={{ padding: '0 16px 16px' }}>
          <div className="wash-reminder-filters">
            <button
              type="button"
              className={`btn btn-sm ${sourceFilter === '' ? 'btn-primary' : 'btn-secondary'}`}
              onClick={() => setSourceFilter('')}
            >
              全部
            </button>
            {SOURCE_OPTIONS.map((option) => (
              <button
                key={option.value}
                type="button"
                className={`btn btn-sm wash-reminder-filter ${sourceFilter === option.value ? 'is-active' : ''}`}
                onClick={() => setSourceFilter(option.value)}
              >
                <span className="wash-reminder-source__dot" style={{ backgroundColor: option.color }} />
                {option.label}
              </button>
            ))}
          </div>
          <label className="field">
            <span className="field-label">搜尋地區、地址、電話</span>
            <input value={query} onChange={(event) => setQuery(event.target.value)} />
          </label>
        </div>
      </section>

      <section className="card table-card" style={{ marginBottom: 16 }}>
        <div className="card-header">
          <h2 className="card-title">該聯絡了（{loading ? '…' : dueItems.length}）</h2>
        </div>
        {loading ? <p className="hint">載入中…</p> : (
          <CustomerTable
            items={dueItems}
            busyKey={busyKey}
            onContact={handleContact}
            onClear={handleClear}
          />
        )}
      </section>

      <section className="card table-card">
        <div className="card-header">
          <h2 className="card-title">還沒滿一年（{loading ? '…' : waitingItems.length}）</h2>
          <button
            type="button"
            className="btn btn-secondary btn-sm"
            onClick={() => setShowWaiting((open) => !open)}
          >
            {showWaiting ? '收合' : '展開'}
          </button>
        </div>
        {showWaiting && !loading ? (
          <CustomerTable
            items={waitingItems}
            busyKey={busyKey}
            onContact={handleContact}
            onClear={handleClear}
          />
        ) : null}
      </section>
    </Layout>
  );
}
