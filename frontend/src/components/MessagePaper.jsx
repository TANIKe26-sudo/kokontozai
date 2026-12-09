import './MessagePaper.css';

export default function MessagePaper({ as: Element = 'article', className = '', children, ...props }) {
  return (
    <Element className={className} {...props}>
      <img className="message-paper-image" src="/images/paper.png" alt="" />
      {children}
    </Element>
  );
}
