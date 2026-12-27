import bank from 'bootstrap-icons/icons/bank.svg?raw';
import phone from 'bootstrap-icons/icons/phone.svg?raw';
import cash from 'bootstrap-icons/icons/cash-stack.svg?raw';
export const ACCOUNT_ICON = (method) => (method === 'Bank' ? bank : method === 'Cash' ? cash : phone);
