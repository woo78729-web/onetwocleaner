import { useEffect, useMemo, useState } from 'react';
import { api } from '../api/client';
import { Pagination } from './Pagination';
import { useAuth } from '../context/AuthContext';
import { canManageSchedulePricing } from '../utils/permissions';
import { formatDateOnly, formatTimeValue } from '../utils/scheduleCalendar';

function normalizePhone(value) {
  return String(value || '').replace(/\s+/g, '');
}

const HISTORY_PAGE_SIZE = 3;

export function CustomerWashHistory({ phone, onApply }) {
  const { user } = useAuth();
  const showPricing = canManageSchedulePricing(user);
  const [history, setHistory] = useState(null);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const normalizedPhone = useMemo(() => normalizePhone(phone), [phone]);

  useEffect(() => {
    setPage(1);
  }, [normalizedPhone]);

  useEffect(() => {
    if (normalizedPhone.length < 8) {
      setHistory(null);
      return undefined;
    }

    let cancelled = false;
    const timer = window.setTimeout(async () => {
      setLoading(true);

      try {
        const result = await api.customerLookup(normalizedPhone);

        if (!cancelled) {
          setHistory(result.data);
        }
      } catch {
        if (!cancelled) {
          setHistory(null);
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }, 400);

    return () => {
      cancelled = true;
      window.clearTimeout(timer);
    };
  }, [normalizedPhone]);

  const schedules = history?.schedules || [];
  const lastPage = Math.max(1, Math.ceil(schedules.length / HISTORY_PAGE_SIZE));
  const currentPage = Math.min(page, lastPage);
  const visibleSchedules = schedules.slice(
    (currentPage - 1) * HISTORY_PAGE_SIZE,
    currentPage * HISTORY_PAGE_SIZE,
  );

  if (normalizedPhone.length < 8) {
    return null;
  }

  if (loading) {
    return <p className="hint customer-history">正在查詢清洗紀錄...</p>;
  }

  if (!schedules.length) {
    return null;
  }

  return (
    <section className="customer-history">
      <div className="customer-history__header">
        <strong>此客戶曾清洗 {schedules.length} 次</strong>
        <span className="hint">先顯示最近 3 筆，其餘可換頁查看</span>
      </div>
      <div className="table-wrap customer-history__table">
        <table className="data-table">
          <thead>
            <tr>
              <th>日期</th>
              <th>時間</th>
              <th>師傅</th>
              <th>地址</th>
              {showPricing && <th>金額</th>}
              {onApply && <th>操作</th>}
            </tr>
          </thead>
          <tbody>
            {visibleSchedules.map((schedule) => (
              <tr key={schedule.id}>
                <td>{formatDateOnly(schedule.work_date)}</td>
                <td>{formatTimeValue(schedule.start_time)}</td>
                <td>{schedule.user?.name || '-'}</td>
                <td>{schedule.customer_address}</td>
                {showPricing && <td className="num">{schedule.cleaning_price || '-'} 元</td>}
                {onApply && (
                  <td>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={() => onApply(schedule)}>
                      帶入
                    </button>
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {lastPage > 1 && (
        <Pagination
          pagination={{
            current_page: currentPage,
            last_page: lastPage,
            total: schedules.length,
          }}
          onPageChange={setPage}
        />
      )}
    </section>
  );
}
