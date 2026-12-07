import AuthenticatedLayout from './AuthenticatedLayout';
import '../../css/fleet-dashboard.css';
import '../../css/fleet-records.css';

export default function FleetRecordsLayout({ children, ...props }) {
    return <AuthenticatedLayout {...props} theme="fleet"><div className="fleet-records">{children}</div></AuthenticatedLayout>;
}
